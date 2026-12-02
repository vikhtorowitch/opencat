<?php
// OpenCat — новости
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
	check_csrf();

	if ($a === 'save') {
		$id = (int)($_POST['id'] ?? 0);
		$title = trim($_POST['title'] ?? '');
		if ($title === '') { flash('Введите заголовок новости', 'err'); redirect('news.php'); }

		$slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
		$slug = slug_unique('news', $slug, $id);
		$content = sanitize_html($_POST['content'] ?? '');
		$pub = trim($_POST['published_at'] ?? '');
		if ($pub === '') $pub = date('Y-m-d');

		if ($id) {
			q("UPDATE news SET title=?, slug=?, content=?, seo_title=?, seo_description=?, published_at=?, is_active=?, updated_at=? WHERE id=?",
				[$title, $slug, $content, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
					 $pub . ' 12:00:00', isset($_POST['is_active']) ? 1 : 0, now(), $id]);
			flash('Новость сохранена');
		} else {
			q("INSERT INTO news (title, slug, content, seo_title, seo_description, published_at, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)",
				[$title, $slug, $content, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
					 $pub . ' 12:00:00', isset($_POST['is_active']) ? 1 : 0, now(), now()]);
			$id = (int)last_id();
			flash('Новость добавлена');
		}
		cache_clear();
		redirect('news.php?a=edit&id=' . $id);
	}

	if ($a === 'delete') {
		q("DELETE FROM news WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Новость удалена');
		cache_clear();
		redirect('news.php');
	}
}

admin_layout_start('Новости', 'news');

if ($a === 'edit'):
	$n = $id ? q1("SELECT * FROM news WHERE id=?", [$id]) : null;
	$pub = $n ? substr((string)$n['published_at'], 0, 10) : date('Y-m-d');
?>
<div class="panel">
	<h2><?= $n ? 'Изменить новость' : 'Новая новость' ?></h2>
	<form method="post" action="news.php?a=save">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$id ?>">

		<label>Заголовок * <input name="title" value="<?= e($n['title'] ?? '') ?>" required data-slug-from="slug"></label>
		<label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($n['slug'] ?? '') ?>" placeholder="заполнится автоматически"></label>
		<label>Дата публикации <input type="date" name="published_at" value="<?= e($pub) ?>"></label>

		<label>Текст новости</label>
		<textarea class="rte-src" name="content" rows="12"><?= e($n['content'] ?? '') ?></textarea>

		<fieldset class="seo-box">
			<legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
			<label>Title <input name="seo_title" value="<?= e($n['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($n['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
			<label>Description <textarea name="seo_description" rows="2"><?= e($n['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: начало текста новости</span></label>
		</fieldset>

		<label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($n['is_active']) || $n['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>

		<button class="btn btn-pri" type="submit">Сохранить</button>
		<a class="btn" href="news.php">Отмена</a>
	</form>
</div>

<?php else:
	$rows = q("SELECT * FROM news ORDER BY published_at DESC, id DESC")->fetchAll();
?>
<p><a class="btn btn-pri" href="news.php?a=edit">+ Добавить новость</a></p>
<div class="panel">
	<table>
		<thead><tr><th>Новость</th><th>Дата</th><th>Показ</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $r): ?>
		<tr>
			<td><a href="news.php?a=edit&id=<?= (int)$r['id'] ?>"><strong><?= e($r['title']) ?></strong></a></td>
			<td class="muted"><?= e(substr((string)$r['published_at'], 0, 10)) ?></td>
			<td><?= $r['is_active'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
			<td class="ta-r">
				<a class="btn btn-sm" href="<?= e(root_base() . '/news/' . $r['slug']) ?>" target="_blank">На сайте</a>
				<form method="post" class="inline" onsubmit="return confirm('Удалить новость «<?= e($r['title']) ?>»?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="4" class="muted">Новостей нет.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
