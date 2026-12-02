<?php
// OpenCat — «Каталог товаров»: дерево разделов и товары на одной странице
require __DIR__ . '/_inc.php';

$a   = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$id  = (int)($_GET['id'] ?? 0);
$sel = max(0, (int)($_GET['cat'] ?? 0)); // выбранный раздел, 0 — корень

/** Товаров в разделе с учётом вложенных */
function cat_subtree_count(int $cid, array $tree, array $counts): int {
	$n = $counts[$cid] ?? 0;
	foreach ($tree['byId'][$cid]['children'] ?? [] as $c) $n += cat_subtree_count((int)$c, $tree, $counts);
	return $n;
}

/** Сохранить варианты товара (название + картинка) */
function catalog_save_variants(int $pid): void {
	$existing = [];
	foreach (variants_of($pid, false) as $v) $existing[(int)$v['id']] = $v;

	// существующие варианты: изменение/удаление
	foreach ((array)($_POST['variant'] ?? []) as $vid => $data) {
		$vid = (int)$vid;
		if (!isset($existing[$vid]) || !is_array($data)) continue;
		$v = $existing[$vid];

		if (!empty($data['del'])) {
			if ((string)$v['image'] !== '') img_unlink($v['image']);
			q("DELETE FROM product_variants WHERE id=?", [$vid]);
			continue;
		}

		$name = trim((string)($data['name'] ?? ''));
		$image = (string)$v['image'];

		$tmp = $_FILES['variant_img']['tmp_name'][$vid] ?? '';
		if ($tmp && is_uploaded_file($tmp) && img_allowed($tmp)) {
			$new = img_process($tmp);
			if ($new) {
				if ($image !== '') img_unlink($image);
				$image = $new;
			}
		}

		if ($name === '' && $image === '') {
			q("DELETE FROM product_variants WHERE id=?", [$vid]);
			continue;
		}
		q("UPDATE product_variants SET name=?, image=?, sort=?, is_active=?, updated_at=? WHERE id=?",
			[$name !== '' ? $name : 'Вариант', $image, (int)($data['sort'] ?? 0), empty($data['off']) ? 1 : 0, now(), $vid]);
	}

	// новые варианты (несколько пустых строк в форме)
	foreach ((array)($_POST['new_variant_name'] ?? []) as $i => $name) {
		$name = trim((string)$name);
		$tmp = $_FILES['new_variant_img']['tmp_name'][$i] ?? '';
		$hasFile = $tmp && is_uploaded_file($tmp) && img_allowed($tmp);
		if ($name === '' && !$hasFile) continue;

		$image = $hasFile ? img_process($tmp) : null;
		q("INSERT INTO product_variants (product_id, name, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,1,?,?)",
			[$pid, $name !== '' ? $name : 'Вариант', $image, 1000 + (int)$i, now(), now()]);
	}
}

/** Сохранить значения параметров товара (только параметры его раздела) */
function catalog_save_params(int $pid, int $catId): void {
	$post = (array)($_POST['param'] ?? []);
	$list = params_by_category($catId);
	$keep = [];
	foreach ($list as $pp) {
		$ppid = (int)$pp['id'];
		$keep[] = $ppid;
		$v = (isset($post[$ppid]) && is_scalar($post[$ppid])) ? trim((string)$post[$ppid]) : '';
		if ($pp['type'] === 'bool' && $v !== '0' && $v !== '1') $v = '';
		if ($pp['type'] === 'number') {
			$v = str_replace(',', '.', $v);
			if ($v !== '' && !is_numeric($v)) $v = '';
		}
		q("DELETE FROM product_params WHERE product_id=? AND param_id=?", [$pid, $ppid]);
		if ($v !== '') q("INSERT INTO product_params (product_id, param_id, value) VALUES (?,?,?)", [$pid, $ppid, $v]);
	}
	// если товар перенесли в другой раздел — убираем значения чужих параметров
	if ($keep) {
		$ph = implode(',', array_fill(0, count($keep), '?'));
		q("DELETE FROM product_params WHERE product_id=? AND param_id NOT IN ($ph)", array_merge([$pid], $keep));
	} else {
		q("DELETE FROM product_params WHERE product_id=?", [$pid]);
	}
}

/** Опции для select «родительский раздел» (без себя и своих потомков) */
function cat_options(array $tree, array $ids, int $selected, int $selfId, array $forbidden, int $level = 0): void {
	foreach ($ids as $cid) {
		if ((int)$cid === $selfId || in_array((int)$cid, $forbidden, true)) continue;
		$c = $tree['byId'][$cid];
		echo '<option value="' . (int)$cid . '"' . ($selected === (int)$cid ? ' selected' : '') . '>'
			. str_repeat('&nbsp;&nbsp;&nbsp;', $level) . e($c['title']) . '</option>';
		if ($c['children']) cat_options($tree, $c['children'], $selected, $selfId, $forbidden, $level + 1);
	}
}

/** Строки дерева разделов */
function cat_tree_rows(array $tree, array $ids, array $counts, int $level, int $sel): void {
	foreach ($ids as $cid) {
		$c = $tree['byId'][$cid];
		$direct = $counts[(int)$cid] ?? 0;
		$deep = cat_subtree_count((int)$cid, $tree, $counts) - $direct;
		$active = $sel === (int)$cid;
		?>
		<tr class="<?= $active ? 'cat-row-active' : '' ?>" data-sort-id="<?= (int)$c['id'] ?>" data-sort-scope="<?= (int)$c['parent_id'] ?>">
			<td class="sort-cell"><span class="drag-handle" title="Перетащите, чтобы изменить порядок">⋮⋮</span></td>
			<td>
				<span class="cat-indent" style="padding-left:<?= $level * 20 ?>px"></span>
				<?php if ($level): ?><span class="cat-branch">└</span><?php endif; ?>
				<a href="catalog.php?cat=<?= (int)$c['id'] ?>"><strong><?= e($c['title']) ?></strong></a>
				<?php if (!$c['is_active']): ?> <span class="pill">скрыт</span><?php endif; ?>
			</td>
			<td class="muted" title="в разделе: <?= (int)$direct ?>, в подразделах: <?= (int)$deep ?>">
				<?= (int)$direct ?><?php if ($deep > 0): ?> <span class="cat-deep">+<?= (int)$deep ?></span><?php endif; ?>
			</td>
			<td class="ta-r nowrap">
				<a class="btn btn-sm" href="catalog.php?cat=<?= (int)$c['id'] ?>">Товары</a>
				<a class="btn btn-sm" href="params.php?cat=<?= (int)$c['id'] ?>">Параметры</a>
				<a class="btn btn-sm" href="catalog.php?a=cat_edit&parent=<?= (int)$c['id'] ?>">+ подраздел</a>
				<a class="btn btn-sm" href="catalog.php?a=cat_edit&id=<?= (int)$c['id'] ?>">Изменить</a>
				<form method="post" class="inline" onsubmit="return confirm('Удалить раздел «<?= e($c['title']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="cat_delete">
					<input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php
		if ($c['children']) cat_tree_rows($tree, $c['children'], $counts, $level + 1, $sel);
	}
}

// ---------- Обработчики ----------
if (is_post()) {
	check_csrf();

	if ($a === 'cat_save') {
		$cid = (int)($_POST['id'] ?? 0);
		$title = trim($_POST['title'] ?? '');
		if ($title === '') { flash('Введите название раздела', 'err'); redirect('catalog.php'); }

		$slug = slug_unique('categories', slugify(trim($_POST['slug'] ?? '') ?: $title), $cid);

		// защита от зацикливания: нельзя выбрать в родители себя или своего потомка
		$parent = (int)($_POST['parent_id'] ?? 0);
		if ($cid && ($parent === $cid || in_array($cid, cat_descendants($parent, true), true))) $parent = 0;

		$image = null;
		if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
			if (!img_allowed($_FILES['image']['tmp_name'])) flash('Картинка не загрузилась: допустимы только изображения', 'err');
			else $image = img_process($_FILES['image']['tmp_name']);
		}
		if (!empty($_POST['del_image']) && $cid) {
			$old = q1("SELECT image FROM categories WHERE id=?", [$cid]);
			if ($old && $old['image']) img_unlink($old['image']);
		}

		$vals = [
			$parent, $title, $slug, trim($_POST['description'] ?? ''),
			trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
			(int)($_POST['sort'] ?? 0), isset($_POST['is_active']) ? 1 : 0,
		];

		$oldParent = null;
		if ($cid) {
			$before = q1("SELECT parent_id FROM categories WHERE id=?", [$cid]);
			$oldParent = $before ? (int)$before['parent_id'] : null;

			$sql = "UPDATE categories SET parent_id=?, title=?, slug=?, description=?, seo_title=?, seo_description=?, sort=?, is_active=?, updated_at=?";
			$vals[] = now();
			if ($image) { $sql .= ', image=?'; $vals[] = $image; }
			$vals[] = $cid;
			q($sql . ' WHERE id=?', $vals);
			flash('Раздел сохранён');
		} else {
			$vals[] = $image;
			$vals[] = now();
			$vals[] = now();
			q("INSERT INTO categories (parent_id, title, slug, description, seo_title, seo_description, sort, is_active, image, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)", $vals);
			$cid = (int)last_id();
			flash('Раздел добавлен');
		}

		// порядок: 1 — первый; при занятом номере остальные сдвигаются
		$pos = (int)($_POST['sort'] ?? 0);
		categories_place($cid, $parent, $pos > 0 ? $pos : PHP_INT_MAX);
		if ($oldParent !== null && $oldParent !== $parent) categories_resequence($oldParent);

		cache_clear();
		redirect('catalog.php?cat=' . $cid);
	}

	if ($a === 'cat_delete') {
		$cid = (int)($_POST['id'] ?? 0);
		if (!$cid) { flash('Корневой раздел удалить нельзя', 'err'); redirect('catalog.php'); }
		$kids = (int)qv("SELECT COUNT(*) FROM categories WHERE parent_id=?", [$cid]);
		$prods = (int)qv("SELECT COUNT(*) FROM products WHERE category_id=?", [$cid]);
		if ($kids || $prods) {
			flash('Нельзя удалить раздел: сначала удалите или перенесите вложенные разделы (' . $kids . ') и товары (' . $prods . ')', 'err');
			redirect('catalog.php?cat=' . $cid);
		}
		$old = q1("SELECT image FROM categories WHERE id=?", [$cid]);
		if ($old && $old['image']) img_unlink($old['image']);
		// параметры раздела и их значения
		q("DELETE FROM product_params WHERE param_id IN (SELECT id FROM params WHERE category_id=?)", [$cid]);
		q("DELETE FROM params WHERE category_id=?", [$cid]);
		q("DELETE FROM categories WHERE id=?", [$cid]);
		categories_resequence((int)($old['parent_id'] ?? 0));
		flash('Раздел удалён');
		cache_clear();
		redirect('catalog.php');
	}

	if ($a === 'prod_save') {
		$pid = (int)($_POST['id'] ?? 0);
		$title = trim($_POST['title'] ?? '');
		if ($title === '') { flash('Введите название товара', 'err'); redirect('catalog.php'); }

		$slug = slug_unique('products', slugify(trim($_POST['slug'] ?? '') ?: $title), $pid);
		$price = str_replace([' ', ','], ['', '.'], trim($_POST['price'] ?? '0'));
		$catId = (int)($_POST['category_id'] ?? 0);

		// изображения: существующие минус удалённые + новые
		$imgs = [];
		if ($pid) {
			$old = q1("SELECT images FROM products WHERE id=?", [$pid]);
			$imgs = $old ? (json_decode((string)$old['images'], true) ?: []) : [];
			foreach ((array)($_POST['del_img'] ?? []) as $f) {
				$f = basename((string)$f);
				$k = array_search($f, $imgs, true);
				if ($k !== false) { unset($imgs[$k]); img_unlink($f); }
			}
		}
		if (!empty($_FILES['imgs']) && ($_FILES['imgs']['name'][0] ?? '') !== '') {
			$imgs = array_merge($imgs, img_multi($_FILES['imgs']));
		}
		$imagesJson = json_encode(array_values($imgs), JSON_UNESCAPED_UNICODE);

		$vals = [
			$catId, $title, $slug, trim($_POST['sku'] ?? ''), $price,
			trim($_POST['short_description'] ?? ''), sanitize_html($_POST['description'] ?? ''), $imagesJson,
			trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
			isset($_POST['is_active']) ? 1 : 0, (int)($_POST['sort'] ?? 0),
			isset($_POST['is_hit']) ? 1 : 0, isset($_POST['is_new']) ? 1 : 0, isset($_POST['is_featured']) ? 1 : 0,
		];

		$oldCat = null;
		if ($pid) {
			$before = q1("SELECT category_id FROM products WHERE id=?", [$pid]);
			$oldCat = $before ? (int)$before['category_id'] : null;

			$vals[] = now();
			$vals[] = $pid;
			q("UPDATE products SET category_id=?, title=?, slug=?, sku=?, price=?, short_description=?, description=?, images=?, seo_title=?, seo_description=?, is_active=?, sort=?, is_hit=?, is_new=?, is_featured=?, updated_at=? WHERE id=?", $vals);
			catalog_save_params($pid, $catId);
			catalog_save_variants($pid);

			$pos = (int)($_POST['sort'] ?? 0);
			products_place($pid, $catId, $pos > 0 ? $pos : PHP_INT_MAX);
			if ($oldCat !== null && $oldCat !== $catId) products_resequence($oldCat);

			flash('Товар сохранён');
			cache_clear();
			redirect('catalog.php?cat=' . $catId . '&a=prod_edit&id=' . $pid);
		}
		$vals[] = now();
		$vals[] = now();
		q("INSERT INTO products (category_id, title, slug, sku, price, short_description, description, images, seo_title, seo_description, is_active, sort, is_hit, is_new, is_featured, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", $vals);
		$pid = (int)last_id();
		catalog_save_params($pid, $catId);
		catalog_save_variants($pid);

		$pos = (int)($_POST['sort'] ?? 0);
		products_place($pid, $catId, $pos > 0 ? $pos : PHP_INT_MAX);

		flash('Товар добавлен');
		cache_clear();
		redirect('catalog.php?cat=' . $catId);
	}

	if ($a === 'prod_delete') {
		$pid = (int)($_POST['id'] ?? 0);
		$catId = (int)($_POST['cat'] ?? 0);
		$old = q1("SELECT images, category_id FROM products WHERE id=?", [$pid]);
		if ($old) {
			foreach (json_decode((string)$old['images'], true) ?: [] as $f) img_unlink($f);
			foreach (variants_of($pid, false) as $v) {
				if ((string)$v['image'] !== '') img_unlink($v['image']);
			}
			q("DELETE FROM product_variants WHERE product_id=?", [$pid]);
			q("DELETE FROM product_params WHERE product_id=?", [$pid]);
			q("DELETE FROM products WHERE id=?", [$pid]);
			products_resequence((int)($old['category_id'] ?? 0));
			flash('Товар удалён');
		}
		cache_clear();
		redirect('catalog.php?cat=' . $catId);
	}

	// Перетаскивание: поставить элемент перед/после другого (в пределах одного родителя/раздела)
	if ($a === 'reorder') {
		header('Content-Type: application/json; charset=utf-8');
		$kind = (string)($_POST['kind'] ?? '');
		$isCat = $kind === 'cat';
		if ($kind !== 'cat' && $kind !== 'prod') { echo json_encode(['ok' => false, 'error' => 'kind']); exit; }

		$rid = (int)($_POST['id'] ?? 0);
		$target = (int)($_POST['target'] ?? 0);
		$after = (string)($_POST['where'] ?? '') === 'after';
		$table = $isCat ? 'categories' : 'products';
		$scopeField = $isCat ? 'parent_id' : 'category_id';

		$row = q1("SELECT * FROM {$table} WHERE id=?", [$rid]);
		$trow = q1("SELECT * FROM {$table} WHERE id=?", [$target]);
		if (!$row || !$trow || (int)$row[$scopeField] !== (int)$trow[$scopeField]) {
			echo json_encode(['ok' => false, 'error' => 'scope']); exit;
		}
		$scope = (int)$row[$scopeField];
		$ids = $isCat ? categories_ordered($scope) : products_ordered($scope);
		$ids = sort_move_to($ids, $rid, $target, $after);
		sort_apply($table, $ids);
		cache_clear();
		echo json_encode(['ok' => true]);
		exit;
	}
}

// ---------- Данные ----------
$tree = categories_tree(true);
$counts = [];
foreach (q("SELECT category_id, COUNT(*) AS c FROM products GROUP BY category_id") as $r) {
	$counts[(int)$r['category_id']] = (int)$r['c'];
}
$totalAll = array_sum($counts);

$selCat = $sel ? cat_by($sel, true) : null;
if ($sel && !$selCat) { $sel = 0; }

// включать подразделы: по умолчанию для корня — да (иначе список пуст)
$sub = isset($_GET['sub']) ? (bool)$_GET['sub'] : ($sel === 0);
$fq  = trim($_GET['fq'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$per  = 25;

admin_layout_start('Каталог товаров', 'catalog');

// ---------- Редактор раздела ----------
if ($a === 'cat_edit'):
	$cid = $id;
	$c = $cid ? q1("SELECT * FROM categories WHERE id=?", [$cid]) : null;
	$parentId = $c ? (int)$c['parent_id'] : (int)($_GET['parent'] ?? 0);
	$forbidden = $cid ? cat_descendants($cid, true) : [];
?>
<div class="panel">
	<h2><?= $c ? 'Изменить раздел' : 'Новый раздел' ?></h2>
	<form method="post" enctype="multipart/form-data" action="catalog.php?a=cat_save">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$cid ?>">

		<label>Родительский раздел
			<select name="parent_id">
				<option value="0">— корень каталога —</option>
				<?php cat_options($tree, $tree['root'], $parentId, $cid, $forbidden); ?>
			</select>
		</label>

		<label>Название * <input name="title" value="<?= e($c['title'] ?? '') ?>" required data-slug-from="slug"></label>
		<label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($c['slug'] ?? '') ?>" placeholder="заполнится автоматически"> <span class="muted">например: elektronika</span></label>
		<label>Описание <textarea name="description" rows="4"><?= e($c['description'] ?? '') ?></textarea></label>
		<label>Картинка <?php if (!empty($c['image'])): ?><span class="img-thumb"><?= img_tag($c['image'], true, '') ?></span><label class="check"><input type="checkbox" name="del_image" value="1"> удалить картинку</label><?php endif; ?>
			<input type="file" name="image" accept="image/*">
		</label>

		<fieldset class="seo-box">
			<legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
			<label>Title (заголовок в поиске) <input name="seo_title" value="<?= e($c['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($c['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
			<label>Description (описание в поиске) <textarea name="seo_description" rows="2"><?= e($c['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: начало описания выше</span></label>
		</fieldset>

		<label>Порядок в родительском разделе <input type="number" name="sort" min="1" value="<?= (int)($c['sort'] ?? 0) ?>">
			<span class="muted">1 — первый. Если номер занят, раздел встанет на него, а остальные сдвинутся. Пусто — в конец.</span></label>
		<label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($c['is_active']) || $c['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>

		<button class="btn btn-pri" type="submit">Сохранить раздел</button>
		<a class="btn" href="catalog.php?cat=<?= (int)($c['parent_id'] ?? $parentId) ?>">Отмена</a>
	</form>
</div>

<?php
// ---------- Редактор товара ----------
elseif ($a === 'prod_edit'):
	$p = $id ? q1("SELECT * FROM products WHERE id=?", [$id]) : null;
	$imgs = $p ? (json_decode((string)$p['images'], true) ?: []) : [];
	$catId = $p ? (int)$p['category_id'] : (int)($_GET['cat'] ?? 0);
	$priceVal = '0';
	if ($p && (string)$p['price'] !== '') $priceVal = rtrim(rtrim((string)$p['price'], '0'), '.');
	$pvars = $id ? variants_of($id, false) : [];
?>
<div class="panel">
	<h2><?= $p ? 'Изменить товар' : 'Новый товар' ?></h2>
	<form method="post" enctype="multipart/form-data" action="catalog.php?a=prod_save">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$id ?>">

		<label>Раздел
			<select name="category_id">
				<option value="0"<?= $catId === 0 ? ' selected' : '' ?>>— корень каталога (без раздела) —</option>
				<?php cat_options($tree, $tree['root'], $catId, 0, []); ?>
			</select>
		</label>

		<label>Название * <input name="title" value="<?= e($p['title'] ?? '') ?>" required data-slug-from="slug"></label>
		<label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($p['slug'] ?? '') ?>" placeholder="заполнится автоматически"></label>
		<label>Артикул <input name="sku" value="<?= e($p['sku'] ?? '') ?>"></label>
		<label>Цена <input name="price" value="<?= e($priceVal) ?>"></label>

		<label>Краткое описание <textarea name="short_description" rows="3"><?= e($p['short_description'] ?? '') ?></textarea> <span class="muted">используется в карточке и в SEO-описании</span></label>
		<label>Полное описание</label>
		<textarea class="rte-src" name="description" rows="10"><?= e($p['description'] ?? '') ?></textarea>

		<fieldset>
			<legend>Фотографии (можно выбрать несколько)</legend>
			<?php if ($imgs): ?>
			<div class="imgs-edit">
				<?php foreach ($imgs as $f): ?>
				<div class="img-edit">
					<span class="img-thumb"><?= img_tag($f, true, '') ?></span>
					<label class="check"><input type="checkbox" name="del_img[]" value="<?= e($f) ?>"> удалить</label>
				</div>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>
			<input type="file" name="imgs[]" multiple accept="image/*">
		</fieldset>

		<fieldset class="variant-box">
			<legend>Варианты (цвет, размер и т. п.)</legend>
			<?php if ($pvars): ?>
			<table class="variant-table">
				<thead><tr><th>Картинка</th><th>Название</th><th>Порядок</th><th>Скрыт</th><th>Удалить</th></tr></thead>
				<tbody>
				<?php foreach ($pvars as $v): $vid = (int)$v['id']; ?>
				<tr>
					<td class="variant-img-cell">
						<?php if ((string)$v['image'] !== ''): ?><span class="img-thumb"><?= img_tag($v['image'], true, '') ?></span><?php endif; ?>
						<input type="file" name="variant_img[<?= $vid ?>]" accept="image/*">
					</td>
					<td><input type="text" name="variant[<?= $vid ?>][name]" value="<?= e($v['name']) ?>" placeholder="например: Красный"></td>
					<td><input type="number" name="variant[<?= $vid ?>][sort]" value="<?= (int)$v['sort'] ?>"></td>
					<td><label class="check"><input type="checkbox" name="variant[<?= $vid ?>][off]" value="1" <?= empty($v['is_active']) ? 'checked' : '' ?>></label></td>
					<td><label class="check"><input type="checkbox" name="variant[<?= $vid ?>][del]" value="1"> удалить</label></td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>

			<div class="variant-new">
				<?php for ($i = 0; $i < 3; $i++): ?>
				<div class="variant-new-row">
					<input type="text" name="new_variant_name[<?= $i ?>]" placeholder="Новый вариант, например «Красный»">
					<input type="file" name="new_variant_img[<?= $i ?>]" accept="image/*">
				</div>
				<?php endfor; ?>
			</div>
			<p class="muted">Картинки вариантов автоматически попадают в галерею товара. На сайте при выборе варианта показывается его картинка,
			а в корзину и заказ попадает название варианта.</p>
		</fieldset>

		<?php
		// Параметры товара: показываем группу выбранного раздела
		$curVals = $p ? param_values((int)$p['id']) : [];
		$byCat = [];
		foreach (q("SELECT * FROM params ORDER BY category_id, sort, id")->fetchAll() as $pp) {
			$byCat[(int)$pp['category_id']][] = $pp;
		}
		?>
		<?php if ($byCat): ?>
		<fieldset class="param-box">
			<legend>Характеристики</legend>
			<p class="muted" style="margin-top:0">
				Набор параметров зависит от раздела.
				<a href="params.php?cat=<?= (int)$catId ?>">Настроить параметры раздела</a>
			</p>
			<?php foreach ($byCat as $pcid => $plist): ?>
			<div class="param-group" data-param-group="<?= (int)$pcid ?>" style="<?= $pcid === $catId ? '' : 'display:none' ?>">
				<?php foreach ($plist as $pp): $pv = $curVals[(int)$pp['id']] ?? ''; ?>
				<label><?= e($pp['name']) ?><?php if ((string)$pp['unit'] !== ''): ?> <span class="muted">(<?= e($pp['unit']) ?>)</span><?php endif; ?>
					<?php if ($pp['type'] === 'bool'): ?>
						<select name="param[<?= (int)$pp['id'] ?>]">
							<option value="">—</option>
							<option value="1"<?= $pv === '1' ? ' selected' : '' ?>>Да</option>
							<option value="0"<?= $pv === '0' ? ' selected' : '' ?>>Нет</option>
						</select>
					<?php elseif ($pp['type'] === 'list'): ?>
						<select name="param[<?= (int)$pp['id'] ?>]">
							<option value="">—</option>
							<?php foreach (param_options($pp['options']) as $opt): ?>
							<option value="<?= e($opt) ?>"<?= $pv === $opt ? ' selected' : '' ?>><?= e($opt) ?></option>
							<?php endforeach; ?>
						</select>
					<?php elseif ($pp['type'] === 'number'): ?>
						<input type="number" step="any" name="param[<?= (int)$pp['id'] ?>]" value="<?= e($pv) ?>">
					<?php else: ?>
						<input type="text" name="param[<?= (int)$pp['id'] ?>]" value="<?= e($pv) ?>">
					<?php endif; ?>
				</label>
				<?php endforeach; ?>
			</div>
			<?php endforeach; ?>
			<p class="muted">Пустое значение — параметр не выводится в карточке.</p>
		</fieldset>
		<?php endif; ?>

		<fieldset class="seo-box">
			<legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
			<label>Title <input name="seo_title" value="<?= e($p['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($p['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
			<label>Description <textarea name="seo_description" rows="2"><?= e($p['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: краткое описание товара</span></label>
		</fieldset>

		<label>Порядок в разделе <input type="number" name="sort" min="1" value="<?= (int)($p['sort'] ?? 0) ?>">
			<span class="muted">1 — первый. Если номер занят, товар встанет на него, а остальные сдвинутся. Пусто — в конец.</span></label>
		<label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($p['is_active']) || $p['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>

		<fieldset class="marks-box">
			<legend>Метки и витрина</legend>
			<label class="check"><input type="checkbox" name="is_hit" value="1" <?= !empty($p['is_hit']) ? 'checked' : '' ?>> <span class="mark-hit">Хит</span> <span class="muted">— плашка на карточке</span></label>
			<label class="check"><input type="checkbox" name="is_new" value="1" <?= !empty($p['is_new']) ? 'checked' : '' ?>> <span class="mark-new">Новинка</span> <span class="muted">— плашка на карточке</span></label>
			<label class="check"><input type="checkbox" name="is_featured" value="1" <?= !empty($p['is_featured']) ? 'checked' : '' ?>> <span class="mark-pop">Популярный</span> <span class="muted">— выводится в блоке «Популярные товары» на главной</span></label>
		</fieldset>

		<button class="btn btn-pri" type="submit">Сохранить товар</button>
		<a class="btn" href="catalog.php?cat=<?= (int)$catId ?>">Отмена</a>
	</form>
</div>

<?php
// ---------- Основной вид: дерево + товары ----------
else:
	// хлебная цепочка выбранного раздела
	$chain = $sel ? cat_chain($sel, true) : [];
	$where = [];
	$params = [];
	if ($sel === 0 && !$sub) {
		$where[] = 'category_id=0';
	} elseif ($sel > 0) {
		$ids = $sub ? cat_descendants($sel, true) : [$sel];
		$where[] = 'category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
		$params = array_merge($params, $ids);
	}
	if ($fq !== '') { $where[] = 'title LIKE ?'; $params[] = '%' . $fq . '%'; }
	$wSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
	$total = (int)qv("SELECT COUNT(*) FROM products" . $wSql, $params);
	$offset = ($page - 1) * $per;
	$rows = q("SELECT * FROM products" . $wSql . " ORDER BY sort, id DESC LIMIT $per OFFSET $offset", $params)->fetchAll();
?>
<div class="panel">
	<div class="cat-head">
		<h2 style="margin:0">Разделы</h2>
		<a class="btn btn-pri btn-sm" href="catalog.php?a=cat_edit&parent=0">+ Раздел</a>
	</div>
	<table class="cat-tree" data-sortable="cat" data-csrf="<?= e(csrf_token()) ?>">
		<thead><tr><th class="sort-cell"></th><th>Раздел</th><th>Товаров</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
			<tr class="<?= $sel === 0 ? 'cat-row-active' : '' ?>">
				<td class="sort-cell"></td>
				<td><a href="catalog.php?cat=0"><strong>Каталог (корень)</strong></a> <span class="muted">— товары без раздела и все разделы</span></td>
				<td class="muted" title="без раздела: <?= (int)($counts[0] ?? 0) ?>, в разделах: <?= (int)($totalAll - ($counts[0] ?? 0)) ?>">
					<?= (int)($counts[0] ?? 0) ?><?php if ($totalAll - ($counts[0] ?? 0) > 0): ?> <span class="cat-deep">+<?= (int)($totalAll - ($counts[0] ?? 0)) ?></span><?php endif; ?>
				</td>
				<td class="ta-r nowrap">
					<a class="btn btn-sm" href="catalog.php?a=cat_edit&parent=0">+ Раздел</a>
					<a class="btn btn-sm" href="params.php?cat=0">Параметры</a>
				</td>
			</tr>
			<?php if ($tree['root']): cat_tree_rows($tree, $tree['root'], $counts, 0, $sel); ?>
			<?php else: ?><tr><td colspan="4" class="muted">Разделов пока нет — добавьте первый.</td></tr><?php endif; ?>
		</tbody>
	</table>
	<p class="muted" style="margin:10px 0 0">Перетаскивайте строки за значок ⋮⋮, чтобы менять порядок (в пределах одного родительского раздела).</p>
</div>

<div class="panel">
	<div class="cat-head">
		<h2 style="margin:0">
			Товары:
			<a href="catalog.php?cat=0">Каталог</a>
			<?php foreach ($chain as $c): ?>
				<span class="crumb-sep">/</span> <a href="catalog.php?cat=<?= (int)$c['id'] ?>"><?= e($c['title']) ?></a>
			<?php endforeach; ?>
		</h2>
		<a class="btn btn-pri btn-sm" href="catalog.php?a=prod_edit&cat=<?= (int)$sel ?>">+ Товар</a>
	</div>

	<form class="filter-bar" method="get" action="catalog.php">
		<input type="hidden" name="cat" value="<?= (int)$sel ?>">
		<input type="search" name="fq" value="<?= e($fq) ?>" placeholder="Поиск по названию">
		<label class="check"><input type="checkbox" name="sub" value="1" <?= $sub ? 'checked' : '' ?> onchange="this.form.submit()"> включая подразделы</label>
		<button class="btn" type="submit">Найти</button>
		<?php if ($fq !== '' || $sel !== 0): ?><a class="btn" href="catalog.php?cat=<?= (int)$sel ?>">Сбросить</a><?php endif; ?>
	</form>

	<p class="muted">Найдено товаров: <?= $total ?></p>
	<table data-sortable="prod" data-csrf="<?= e(csrf_token()) ?>">
		<thead><tr><th class="sort-cell"></th><th>Товар</th><th>Раздел</th><th>Цена</th><th>Показ</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $r):
			$rcat = $r['category_id'] ? cat_by((int)$r['category_id'], true) : null; ?>
		<tr data-sort-id="<?= (int)$r['id'] ?>" data-sort-scope="<?= (int)$r['category_id'] ?>">
			<td class="sort-cell"><span class="drag-handle" title="Перетащите, чтобы изменить порядок">⋮⋮</span></td>
			<td><a href="catalog.php?a=prod_edit&id=<?= (int)$r['id'] ?>&cat=<?= (int)$sel ?>"><strong><?= e($r['title']) ?></strong></a></td>
			<td class="muted"><?= $rcat ? e($rcat['title']) : 'корень' ?></td>
			<td><?= money($r['price']) ?></td>
			<td><?= $r['is_active'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
			<td class="ta-r nowrap">
				<a class="btn btn-sm" href="<?= e(root_base() . product_url($r, true)) ?>" target="_blank">На сайте</a>
				<form method="post" class="inline" onsubmit="return confirm('Удалить товар «<?= e($r['title']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="prod_delete">
					<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
					<input type="hidden" name="cat" value="<?= (int)$sel ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?>
		<tr><td colspan="6" class="muted">
			<?= $sel === 0 && !$sub ? 'В корне каталога пока нет товаров без раздела.' : 'Товаров не найдено.' ?>
		</td></tr>
		<?php endif; ?>
		</tbody>
	</table>
	<p class="muted" style="margin:10px 0 0">Перетаскивайте товары за значок ⋮⋮, чтобы менять порядок внутри раздела.
	Чтобы перенести товар в другой раздел, откройте его карточку и смените раздел.</p>
	<?php echo admin_pager($total, $page, $per, 'catalog.php', ['cat' => $sel ?: '', 'fq' => $fq, 'sub' => $sub ? '1' : '']); ?>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
