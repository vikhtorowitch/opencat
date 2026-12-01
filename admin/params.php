<?php
// OpenCat — параметры товаров раздела (характеристики и фильтр)
require __DIR__ . '/_inc.php';

$a   = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$cat = max(0, (int)($_GET['cat'] ?? 0));
$id  = (int)($_GET['id'] ?? 0);

$catRow = $cat ? cat_by($cat, true) : null;
$catName = $catRow ? $catRow['title'] : 'Корень каталога';
$backUrl = 'catalog.php' . ($cat ? '?cat=' . $cat : '');

// ---------- Обработчики ----------
if (is_post()) {
	check_csrf();

	if ($a === 'save') {
		$pid = (int)($_POST['id'] ?? 0);
		$name = trim($_POST['name'] ?? '');
		if ($name === '') { flash('Введите название параметра', 'err'); redirect('params.php?cat=' . $cat); }

		$types = param_types();
		$type = (string)($_POST['type'] ?? 'string');
		if (!isset($types[$type])) $type = 'string';

		$code = slugify(trim($_POST['code'] ?? '') ?: $name);
		$code = param_code_unique($cat, $code, $pid);

		$options = null;
		if ($type === 'list') {
			$lines = preg_split('/\r\n|\r|\n/', (string)($_POST['options'] ?? ''));
			$opts = [];
			foreach ($lines as $l) {
				$l = trim($l);
				if ($l !== '') $opts[] = $l;
			}
			$options = json_encode(array_values(array_unique($opts)), JSON_UNESCAPED_UNICODE);
		}
		$unit = $type === 'number' ? trim($_POST['unit'] ?? '') : '';

		$vals = [
			$cat, $name, $code, $type, $unit, $options,
			(int)($_POST['sort'] ?? 0),
			isset($_POST['in_filter']) ? 1 : 0,
			isset($_POST['in_card']) ? 1 : 0,
		];
		if ($pid) {
			$vals[] = now();
			$vals[] = $pid;
			q("UPDATE params SET category_id=?, name=?, code=?, type=?, unit=?, options=?, sort=?, in_filter=?, in_card=?, updated_at=? WHERE id=?", $vals);
			flash('Параметр сохранён');
		} else {
			$vals[] = now();
			$vals[] = now();
			q("INSERT INTO params (category_id, name, code, type, unit, options, sort, in_filter, in_card, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)", $vals);
			flash('Параметр добавлен');
		}
		cache_clear();
		redirect('params.php?cat=' . $cat);
	}

	if ($a === 'delete') {
		$pid = (int)($_POST['id'] ?? 0);
		q("DELETE FROM product_params WHERE param_id=?", [$pid]);
		q("DELETE FROM params WHERE id=?", [$pid]);
		flash('Параметр удалён');
		cache_clear();
		redirect('params.php?cat=' . $cat);
	}

	if ($a === 'copy') {
		$src = (int)($_POST['src'] ?? -1);
		if ($src < 0 || $src === $cat) {
			flash('Выберите другой раздел для копирования', 'err');
			redirect('params.php?cat=' . $cat);
		}
		$n = 0;
		foreach (params_by_category($src) as $sp) {
			$code = param_code_unique($cat, (string)$sp['code']);
			q("INSERT INTO params (category_id, name, code, type, unit, options, sort, in_filter, in_card, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
				[$cat, $sp['name'], $code, $sp['type'], $sp['unit'], $sp['options'], (int)$sp['sort'], (int)$sp['in_filter'], (int)$sp['in_card'], now(), now()]);
			$n++;
		}
		flash($n ? 'Скопировано параметров: ' . $n : 'В выбранном разделе нет параметров', $n ? 'ok' : 'err');
		cache_clear();
		redirect('params.php?cat=' . $cat);
	}
}

// ---------- Данные ----------
$rows = params_by_category($cat);
$p = ($a === 'edit' && $id) ? q1("SELECT * FROM params WHERE id=? AND category_id=?", [$id, $cat]) : null;

// разделы, из которых можно скопировать параметры
$srcCats = q("SELECT DISTINCT category_id FROM params ORDER BY category_id")->fetchAll();

admin_layout_start('Параметры: ' . $catName, 'catalog');
?>
<p class="muted">
	<a href="<?= e($backUrl) ?>">&larr; Назад в «Каталог товаров»</a>
	· Параметры задаются для раздела «<?= e($catName) ?>» и используются в фильтре каталога и в карточке товара.
</p>

<?php if ($a === 'edit'): ?>
<div class="panel">
	<h2><?= $p ? 'Изменить параметр' : 'Новый параметр' ?></h2>
	<form method="post" action="params.php?a=save&cat=<?= (int)$cat ?>">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$id ?>">

		<label>Название * <input name="name" value="<?= e($p['name'] ?? '') ?>" required data-slug-from="code" placeholder="например: Материал"></label>
		<label>Код (для фильтра и URL) <input name="code" value="<?= e($p['code'] ?? '') ?>" placeholder="заполнится автоматически"> <span class="muted">латиницей; используется в адресе фильтра</span></label>

		<label>Тип
			<select name="type" id="param-type">
				<?php foreach (param_types() as $k => $lbl): ?>
				<option value="<?= e($k) ?>"<?= (($p['type'] ?? 'string') === $k) ? ' selected' : '' ?>><?= e($lbl) ?></option>
				<?php endforeach; ?>
			</select>
		</label>

		<label data-type-only="number">Единица измерения <input name="unit" value="<?= e($p['unit'] ?? '') ?>" placeholder="мм, кг, Вт…"></label>

		<label data-type-only="list">Варианты списка <textarea name="options" rows="6" placeholder="по одному в строке"><?= e(implode("\n", param_options($p['options'] ?? ''))) ?></textarea> <span class="muted">каждый вариант — с новой строки; в фильтре будут галочки</span></label>

		<label>Порядок сортировки <input type="number" name="sort" value="<?= (int)($p['sort'] ?? 0) ?>"></label>
		<label class="check"><input type="checkbox" name="in_filter" value="1" <?= (!isset($p['in_filter']) || $p['in_filter']) ? 'checked' : '' ?>> Показывать в фильтре каталога</label>
		<label class="check"><input type="checkbox" name="in_card" value="1" <?= (!isset($p['in_card']) || $p['in_card']) ? 'checked' : '' ?>> Показывать в карточке товара</label>

		<button class="btn btn-pri" type="submit">Сохранить</button>
		<a class="btn" href="params.php?cat=<?= (int)$cat ?>">Отмена</a>
	</form>
</div>

<?php else: ?>

<div class="panel">
	<div class="cat-head">
		<h2 style="margin:0">Параметры раздела</h2>
		<a class="btn btn-pri btn-sm" href="params.php?a=edit&cat=<?= (int)$cat ?>">+ Параметр</a>
	</div>

	<table>
		<thead><tr><th>Название</th><th>Код</th><th>Тип</th><th>Фильтр</th><th>Карточка</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $r): ?>
		<tr>
			<td><a href="params.php?a=edit&cat=<?= (int)$cat ?>&id=<?= (int)$r['id'] ?>"><strong><?= e($r['name']) ?></strong></a>
				<?php if ($r['type'] === 'number' && $r['unit']): ?><span class="muted">(<?= e($r['unit']) ?>)</span><?php endif; ?>
				<?php if ($r['type'] === 'list'): ?><div class="muted"><?= e(implode(', ', param_options($r['options']))) ?></div><?php endif; ?>
			</td>
			<td class="muted"><code><?= e($r['code']) ?></code></td>
			<td><?= e(param_type_label((string)$r['type'])) ?></td>
			<td><?= $r['in_filter'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
			<td><?= $r['in_card'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
			<td class="ta-r nowrap">
				<a class="btn btn-sm" href="params.php?a=edit&cat=<?= (int)$cat ?>&id=<?= (int)$r['id'] ?>">Изменить</a>
				<form method="post" class="inline" onsubmit="return confirm('Удалить параметр «<?= e($r['name']) ?>»? Значения у товаров тоже удалятся.');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="6" class="muted">Параметров пока нет — добавьте первый.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>

<div class="panel">
	<h2>Скопировать параметры из другого раздела</h2>
	<?php if (count($srcCats) > 1 || (count($srcCats) === 1 && (int)$srcCats[0]['category_id'] !== $cat)): ?>
	<form method="post" action="params.php?a=copy&cat=<?= (int)$cat ?>" class="filter-bar">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<label class="inline-label">Откуда
			<select name="src">
				<?php foreach ($srcCats as $sc):
					$sid = (int)$sc['category_id'];
					if ($sid === $cat) continue;
					$sn = $sid ? (cat_by($sid, true)['title'] ?? ('#' . $sid)) : 'Корень каталога';
				?>
				<option value="<?= $sid ?>"><?= e($sn) ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button class="btn" type="submit">Скопировать</button>
	</form>
	<p class="muted">Копируются только определения параметров; значения у товаров вводятся заново.</p>
	<?php else: ?>
	<p class="muted">Нет других разделов с параметрами для копирования.</p>
	<?php endif; ?>
</div>

<?php endif; ?>

<?php admin_layout_end(); ?>
