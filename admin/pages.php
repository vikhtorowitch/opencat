<?php
// OpenCat — страницы сайта
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
	check_csrf();

	if ($a === 'save') {
		$id = (int)($_POST['id'] ?? 0);
		$title = trim($_POST['title'] ?? '');
		if ($title === '') { flash('Введите название страницы', 'err'); redirect('pages.php'); }

		$slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
		$slug = slug_unique('pages', $slug, $id);
		$content = sanitize_html($_POST['content'] ?? '');

		if ($id) {
			q("UPDATE pages SET title=?, slug=?, content=?, seo_title=?, seo_description=?, is_active=?, in_menu=?, sort=?, updated_at=? WHERE id=?",
				[$title, $slug, $content, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
					 isset($_POST['is_active']) ? 1 : 0, isset($_POST['in_menu']) ? 1 : 0, (int)($_POST['sort'] ?? 0), now(), $id]);
			flash('Страница сохранена');
		} else {
			q("INSERT INTO pages (title, slug, content, seo_title, seo_description, is_active, in_menu, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)",
				[$title, $slug, $content, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
					 isset($_POST['is_active']) ? 1 : 0, isset($_POST['in_menu']) ? 1 : 0, (int)($_POST['sort'] ?? 0), now(), now()]);
			$id = (int)last_id();
			flash('Страница добавлена');
		}
		cache_clear();
		redirect('pages.php?a=edit&id=' . $id);
	}

	if ($a === 'delete') {
		q("DELETE FROM pages WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Страница удалена');
		cache_clear();
		redirect('pages.php');
	}
}

admin_layout_start('Страницы сайта', 'pages');

if ($a === 'edit'):
	$pg = $id ? q1("SELECT * FROM pages WHERE id=?", [$id]) : null;
?>
<div class="panel">
	<h2><?= $pg ? 'Изменить страницу' : 'Новая страница' ?></h2>
	<form method="post" action="pages.php?a=save">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$id ?>">

		<label>Название * <input name="title" value="<?= e($pg['title'] ?? '') ?>" required data-slug-from="slug"></label>
		<label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($pg['slug'] ?? '') ?>" placeholder="заполнится автоматически"> <span class="muted">страница будет по адресу /<?php if ($pg): ?><?= e($pg['slug']) ?><?php else: ?>адрес<?php endif; ?>/</span></label>

		<label>Текст страницы</label>
		<textarea class="rte-src" name="content" rows="14"><?= e($pg['content'] ?? '') ?></textarea>

		<fieldset class="seo-box">
			<legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
			<label>Title <input name="seo_title" value="<?= e($pg['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($pg['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
			<label>Description <textarea name="seo_description" rows="2"><?= e($pg['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: начало текста страницы</span></label>
		</fieldset>

		<label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($pg['is_active']) || $pg['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>
		<label class="check"><input type="checkbox" name="in_menu" value="1" <?= (!empty($pg['in_menu'])) ? 'checked' : '' ?>> Показывать в меню</label>
		<label>Порядок в меню <input type="number" name="sort" value="<?= (int)($pg['sort'] ?? 0) ?>"></label>

		<button class="btn btn-pri" type="submit">Сохранить</button>
		<a class="btn" href="pages.php">Отмена</a>
	</form>
</div>

<?php else:
	$rows = q("SELECT * FROM pages ORDER BY sort, id")->fetchAll();
?>
<p><a class="btn btn-pri" href="pages.php?a=edit">+ Добавить страницу</a></p>
<div class="panel">
	<table>
		<thead><tr><th>Страница</th><th>Адрес</th><th>В меню</th><th>Показ</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $r): ?>
		<tr>
			<td><a href="pages.php?a=edit&id=<?= (int)$r['id'] ?>"><strong><?= e($r['title']) ?></strong></a></td>
			<td class="muted">/<?= e($r['slug']) ?>/</td>
			<td><?= $r['in_menu'] ? 'да' : '—' ?></td>
			<td><?= $r['is_active'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
			<td class="ta-r">
				<a class="btn btn-sm" href="<?= e(root_base() . '/' . $r['slug']) ?>" target="_blank">На сайте</a>
				<form method="post" class="inline" onsubmit="return confirm('Удалить страницу «<?= e($r['title']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="5" class="muted">Страниц нет.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
