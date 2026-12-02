<?php
// OpenCat — заказы
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');
$id = (int)($_GET['id'] ?? 0);

$statusLabels = ['new' => 'Новый', 'process' => 'В обработке', 'done' => 'Выполнен', 'cancel' => 'Отменён'];

if (is_post()) {
	check_csrf();
	if ($a === 'status') {
		$st = $_POST['status'] ?? 'new';
		if (isset($statusLabels[$st])) {
			q("UPDATE orders SET status=? WHERE id=?", [$st, (int)($_POST['id'] ?? 0)]);
			flash('Статус заказа обновлён');
		}
		redirect('orders.php?a=view&id=' . (int)($_POST['id'] ?? 0));
	}
	if ($a === 'delete') {
		$oid = (int)($_POST['id'] ?? 0);
		q("DELETE FROM order_items WHERE order_id=?", [$oid]);
		q("DELETE FROM orders WHERE id=?", [$oid]);
		flash('Заказ удалён');
		redirect('orders.php');
	}
}

if ($a === 'export') {
	header('Content-Type: text/csv; charset=utf-8');
	header('Content-Disposition: attachment; filename="orders-' . date('Ymd-His') . '.csv"');
	$clean = function ($v): string {
		$v = (string)$v;
		return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; // защита от CSV-инъекций
	};
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF"); // BOM, чтобы Excel видел UTF-8
	fputcsv($out, ['№', 'Дата', 'Клиент', 'Телефон', 'E-mail', 'Сумма', 'Статус', 'Комментарий']);
	foreach (q("SELECT * FROM orders ORDER BY id DESC") as $o) {
		fputcsv($out, [
			(int)$o['id'], $clean($o['created_at']), $clean($o['customer_name']), $clean($o['phone']),
			$clean($o['email']), number_format((float)$o['total'], 2, '.', ''),
			$clean($statusLabels[$o['status']] ?? $o['status']), $clean($o['comment']),
		]);
	}
	fclose($out);
	exit;
}

admin_layout_start('Заказы', 'orders');

if ($a === 'view' && $id):
	$o = q1("SELECT * FROM orders WHERE id=?", [$id]);
	if (!$o): ?><p>Заказ не найден. <a href="orders.php">К списку</a></p><?php admin_layout_end(); return; endif;
	$items = q("SELECT * FROM order_items WHERE order_id=? ORDER BY id", [$id])->fetchAll();
?>
<div class="panel">
	<h2>Заказ №<?= (int)$o['id'] ?> от <?= e(substr((string)$o['created_at'], 0, 16)) ?></h2>
	<div class="order-meta">
		<div><strong>Клиент:</strong> <?= e($o['customer_name']) ?></div>
		<?php if ($o['phone']): ?><div><strong>Телефон:</strong> <?= e($o['phone']) ?></div><?php endif; ?>
		<?php if ($o['email']): ?><div><strong>E-mail:</strong> <?= e($o['email']) ?></div><?php endif; ?>
		<?php if ($o['comment']): ?><div><strong>Комментарий:</strong> <?= nl2br(e($o['comment'])) ?></div><?php endif; ?>
	</div>
	<table>
		<thead><tr><th>Товар</th><th>Цена</th><th>Кол-во</th><th>Сумма</th></tr></thead>
		<tbody>
		<?php $sum = 0; foreach ($items as $i): $sum += $i['price'] * $i['qty']; ?>
		<tr>
			<td><?= e($i['title']) ?><?php if (!empty($i['variant_name'])): ?><div class="muted">Вариант: <?= e($i['variant_name']) ?></div><?php endif; ?></td>
			<td><?= money($i['price']) ?></td>
			<td><?= (int)$i['qty'] ?></td>
			<td><?= money($i['price'] * $i['qty']) ?></td>
		</tr>
		<?php endforeach; ?>
		<tr><td colspan="3"><strong>Итого</strong></td><td><strong><?= money($sum) ?></strong></td></tr>
		</tbody>
	</table>

	<form method="post" action="orders.php?a=status" class="inline-form">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
		<label>Статус заказа
			<select name="status">
				<?php foreach ($statusLabels as $k => $lbl): ?>
				<option value="<?= e($k) ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<button class="btn btn-pri" type="submit">Сохранить статус</button>
	</form>

	<div class="order-actions">
		<a class="btn" href="orders.php">К списку заказов</a>
		<form method="post" class="inline" onsubmit="return confirm('Удалить заказ №<?= (int)$o['id'] ?>?');">
			<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
			<input type="hidden" name="a" value="delete">
			<input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
			<button class="btn btn-danger" type="submit">Удалить заказ</button>
		</form>
	</div>
</div>

<?php else:
	$fs = $_GET['fs'] ?? '';
	$page = max(1, (int)($_GET['page'] ?? 1));
	$per = 25;
	$where = '';
	$params = [];
	if (isset($statusLabels[$fs])) { $where = ' WHERE status=?'; $params = [$fs]; }
	$total = (int)qv("SELECT COUNT(*) FROM orders" . $where, $params);
	$offset = ($page - 1) * $per;
	$rows = q("SELECT * FROM orders" . $where . " ORDER BY id DESC LIMIT $per OFFSET $offset", $params)->fetchAll();
?>
<div class="filter-bar">
	<select onchange="if(this.value)location='orders.php?fs='+this.value;else location='orders.php'">
		<option value="">— все статусы —</option>
		<?php foreach ($statusLabels as $k => $lbl): ?>
		<option value="<?= e($k) ?>" <?= $fs === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
		<?php endforeach; ?>
	</select>
	<span class="muted">Всего заказов: <?= $total ?></span>
	<a class="btn" href="orders.php?a=export">Экспорт CSV</a>
</div>
<div class="panel">
	<table>
		<thead><tr><th>№</th><th>Клиент</th><th>Телефон</th><th>Сумма</th><th>Статус</th><th>Дата</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($rows as $o): ?>
		<tr>
			<td><a href="orders.php?a=view&id=<?= (int)$o['id'] ?>"><strong>#<?= (int)$o['id'] ?></strong></a></td>
			<td><?= e($o['customer_name']) ?></td>
			<td><?= e($o['phone']) ?></td>
			<td><?= money($o['total']) ?></td>
			<td><?= e($statusLabels[$o['status']] ?? $o['status']) ?></td>
			<td class="muted"><?= e(substr((string)$o['created_at'], 0, 16)) ?></td>
			<td class="ta-r">
				<form method="post" class="inline" onsubmit="return confirm('Удалить заказ №<?= (int)$o['id'] ?>?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$rows): ?><tr><td colspan="7" class="muted">Заказов пока нет.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?php echo admin_pager($total, $page, $per, 'orders.php', ['fs' => $fs]);
endif; ?>

<?php admin_layout_end(); ?>
