<?php
// OpenCat — 301-редиректы
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');

if (is_post()) {
	check_csrf();
	if ($a === 'add') {
		$from = '/' . trim(trim($_POST['from_url'] ?? ''), '/');
		$to = trim($_POST['to_url'] ?? '');
		$code = ($_POST['code'] ?? '301') === '302' ? 302 : 301;
		if ($from !== '/' && $to !== '') {
			$exist = qv("SELECT id FROM redirects WHERE LOWER(from_url)=?", [mb_strtolower($from, 'UTF-8')]);
			if ($exist) {
				q("UPDATE redirects SET to_url=?, code=? WHERE id=?", [$to, $code, (int)$exist]);
				flash('Редирект обновлён');
			} else {
				q("INSERT INTO redirects (from_url, to_url, code) VALUES (?,?,?)", [$from, $to, $code]);
				flash('Редирект добавлен');
			}
		} else {
			flash('Заполните оба поля: откуда и куда', 'err');
		}
		cache_clear();
		redirect('redirects.php');
	}
	if ($a === 'delete') {
		q("DELETE FROM redirects WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Редирект удалён');
		cache_clear();
		redirect('redirects.php');
	}
}

$rows = q("SELECT * FROM redirects ORDER BY id DESC")->fetchAll();
admin_layout_start('Редиректы', 'redirects');
?>
<p class="muted">Редирект нужен, когда адрес страницы изменился: старый адрес будет перенаправлять посетителя и поисковик на новый. Указывайте путь без домена, например <code>/staryi-tovar</code>.</p>

<div class="panel">
	<h2>Добавить редирект</h2>
	<form method="post" action="redirects.php?a=add" class="filter-bar">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<label class="inline-label">Откуда <input name="from_url" placeholder="/old-page" required></label>
		<label class="inline-label">Куда <input name="to_url" placeholder="/new-page или https://..." required></label>
		<label class="inline-label">Код
			<select name="code">
				<option value="301">301 (навсегда)</option>
				<option value="302">302 (временно)</option>
			</select>
		</label>
		<button class="btn btn-pri" type="submit">Добавить</button>
	</form>
</div>

<div class="panel">
	<table>
		<thead><tr><th>Откуда</th><th>Куда</th><th>Код</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $r): ?>
		<tr>
			<td><code><?= e($r['from_url']) ?></code></td>
			<td><code><?= e($r['to_url']) ?></code></td>
			<td><?= (int)$r['code'] ?></td>
			<td class="ta-r">
				<form method="post" class="inline" onsubmit="return confirm('Удалить редирект?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="4" class="muted">Редиректов нет.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?php admin_layout_end(); ?>
