<?php
// OpenCat — сообщения из формы обратной связи
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');

if (is_post()) {
	check_csrf();
	if ($a === 'read') {
		q("UPDATE messages SET is_read=1 WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Сообщение отмечено как прочитанное');
		redirect('messages.php');
	}
	if ($a === 'unread') {
		q("UPDATE messages SET is_read=0 WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		redirect('messages.php');
	}
	if ($a === 'delete') {
		q("DELETE FROM messages WHERE id=?", [(int)($_POST['id'] ?? 0)]);
		flash('Сообщение удалено');
		redirect('messages.php');
	}
}

$page = max(1, (int)($_GET['page'] ?? 1));
$per = 30;
$total = (int)qv("SELECT COUNT(*) FROM messages");
$offset = ($page - 1) * $per;
$rows = q("SELECT * FROM messages ORDER BY is_read, id DESC LIMIT $per OFFSET $offset")->fetchAll();
admin_layout_start('Сообщения с сайта', 'messages');
?>
<div class="panel">
	<table>
		<thead><tr><th>Кто</th><th>Контакт</th><th>Сообщение</th><th>Дата</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $m): ?>
		<tr class="<?= $m['is_read'] ? 'row-read' : 'row-new' ?>">
			<td><?= e($m['name']) ?></td>
			<td><?= e($m['contact']) ?></td>
			<td class="msg-text"><?= nl2br(e($m['message'])) ?></td>
			<td class="muted"><?= e(substr((string)$m['created_at'], 0, 16)) ?></td>
			<td class="ta-r">
				<form method="post" class="inline">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
					<?php if ($m['is_read']): ?>
					<input type="hidden" name="a" value="unread">
					<button class="btn btn-sm" type="submit">Непрочитано</button>
					<?php else: ?>
					<input type="hidden" name="a" value="read">
					<button class="btn btn-sm" type="submit">Прочитано</button>
					<?php endif; ?>
				</form>
				<form method="post" class="inline" onsubmit="return confirm('Удалить сообщение?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="5" class="muted">Сообщений нет.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?= admin_pager($total, $page, $per, 'messages.php') ?>
<?php admin_layout_end(); ?>
