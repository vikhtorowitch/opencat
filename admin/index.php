<?php
// OpenCat — дашборд
require __DIR__ . '/_inc.php';

// смена своего пароля — доступна любому вошедшему
if (is_post() && ($_POST['a'] ?? '') === 'pass') {
	check_csrf();
	$np = (string)($_POST['new_pass'] ?? '');
	$np2 = (string)($_POST['new_pass2'] ?? '');
	if (strlen($np) < 6) flash('Новый пароль слишком короткий (минимум 6 символов)', 'err');
	elseif ($np !== $np2) flash('Пароли не совпадают', 'err');
	else {
		q("UPDATE users SET pass_hash=? WHERE id=?", [password_hash($np, PASSWORD_DEFAULT), (int)$_SESSION['admin_id']]);
		flash('Пароль изменён');
	}
	redirect('index.php');
}

$stats = [
	'products' => admin_can('catalog') ? (int)qv("SELECT COUNT(*) FROM products") : 0,
	'cats' => admin_can('catalog') ? (int)qv("SELECT COUNT(*) FROM categories") : 0,
	'pages' => admin_can('pages') ? (int)qv("SELECT COUNT(*) FROM pages") : 0,
	'news' => admin_can('news') ? (int)qv("SELECT COUNT(*) FROM news") : 0,
	'orders_new' => admin_can('orders') ? (int)qv("SELECT COUNT(*) FROM orders WHERE status='new'") : 0,
	'orders_all' => admin_can('orders') ? (int)qv("SELECT COUNT(*) FROM orders") : 0,
	'msg_new' => admin_can('messages') ? (int)qv("SELECT COUNT(*) FROM messages WHERE is_read=0") : 0,
];
$recentOrders = admin_can('orders') ? q("SELECT * FROM orders ORDER BY id DESC LIMIT 5") : [];
$statusLabels = ['new' => 'Новый', 'process' => 'В обработке', 'done' => 'Выполнен', 'cancel' => 'Отменён'];

admin_layout_start('Дашборд', 'index');
?>

<?php $fatalLog = function_exists('fatal_log_tail') ? fatal_log_tail(5) : []; ?>
<?php if ($fatalLog): ?>
<div class="flash flash-err">
	<strong>Последние ошибки PHP на сервере</strong> (из <code>cache/last-error.log</code>):
	<?php foreach ($fatalLog as $line): ?><div style="margin-top:6px;font-family:ui-monospace,Consolas,monospace;font-size:12px;white-space:pre-wrap"><?= e($line) ?></div><?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (is_file(ROOT . '/install.php')): ?>
<div class="flash flash-err"><strong>Безопасность:</strong> удалите файл install.php с сервера — установка завершена.</div>
<?php endif; ?>
<?php if (admin_can('update') && function_exists('update_needed') && update_needed()): ?>
<div class="flash flash-warn"><strong>Обновление:</strong> файлы сайта новее установленной версии
	(<?= e(app_version_installed() !== '' ? app_version_installed() : 'версия не записана') ?> → <?= e(app_version()) ?>).
	<a href="update.php">Завершить обновление</a>.</div>
<?php endif; ?>
<?php if (admin_can('settings') && setting('site_url') === ''): ?>
<div class="flash flash-warn"><strong>SEO:</strong> укажите адрес сайта в <a href="settings.php">Настройках</a> — это нужно для правильных canonical и sitemap.</div>
<?php endif; ?>

<div class="stat-grid">
	<?php if (admin_can('orders')): ?><a class="stat" href="orders.php"><strong><?= $stats['orders_new'] ?></strong><span>новых заказов</span></a><?php endif; ?>
	<?php if (admin_can('messages')): ?><a class="stat" href="messages.php"><strong><?= $stats['msg_new'] ?></strong><span>новых сообщений</span></a><?php endif; ?>
	<?php if (admin_can('catalog')): ?>
	<a class="stat" href="catalog.php"><strong><?= $stats['products'] ?></strong><span>товаров</span></a>
	<a class="stat" href="catalog.php"><strong><?= $stats['cats'] ?></strong><span>разделов</span></a>
	<?php endif; ?>
	<?php if (admin_can('pages')): ?><a class="stat" href="pages.php"><strong><?= $stats['pages'] ?></strong><span>страниц</span></a><?php endif; ?>
	<?php if (admin_can('news')): ?><a class="stat" href="news.php"><strong><?= $stats['news'] ?></strong><span>новостей</span></a><?php endif; ?>
</div>

<div class="dash-cols">
	<?php if (admin_can('orders')): ?>
	<div class="panel">
		<h2>Последние заказы</h2>
		<?php if ($recentOrders): ?>
		<table>
			<thead><tr><th>№</th><th>Клиент</th><th>Сумма</th><th>Статус</th><th>Дата</th></tr></thead>
			<tbody>
			<?php foreach ($recentOrders as $o): ?>
			<tr>
				<td><a href="orders.php?a=view&id=<?= (int)$o['id'] ?>">#<?= (int)$o['id'] ?></a></td>
				<td><?= e($o['customer_name']) ?></td>
				<td><?= money($o['total']) ?></td>
				<td><?= e($statusLabels[$o['status']] ?? $o['status']) ?></td>
				<td><?= e(substr((string)$o['created_at'], 0, 16)) ?></td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php else: ?><p class="muted">Заказов пока нет.</p><?php endif; ?>
	</div>
	<?php endif; ?>
	<div class="panel">
		<h2>Быстрые действия</h2>
		<div class="quick-actions">
			<?php if (admin_can('catalog')): ?>
			<a class="btn btn-pri" href="catalog.php?a=prod_edit">+ Добавить товар</a>
			<a class="btn" href="catalog.php?a=cat_edit&parent=0">+ Добавить раздел</a>
			<?php endif; ?>
			<?php if (admin_can('pages')): ?><a class="btn" href="pages.php?a=edit">+ Добавить страницу</a><?php endif; ?>
			<?php if (admin_can('news')): ?><a class="btn" href="news.php?a=edit">+ Добавить новость</a><?php endif; ?>
		</div>
		<?php if (admin_can('settings')): ?>
		<h2>Состояние сайта</h2>
		<p class="muted">Кэш страниц: <?= cache_enabled() ? 'включен' : 'выключен' ?> · PHP <?= PHP_VERSION ?> · БД: <?= db_driver() === 'sqlite' ? 'SQLite' : 'MySQL' ?><?php if (db_prefix() !== ''): ?> · префикс таблиц <code><?= e(db_prefix()) ?></code><?php endif; ?></p>
		<form method="post" action="settings.php?a=clearcache">
			<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
			<button class="btn" type="submit">Очистить кэш сайта</button>
		</form>
		<?php endif; ?>
		<h2>Мой пароль</h2>
		<form method="post" action="index.php" class="pass-fields">
			<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
			<input type="hidden" name="a" value="pass">
			<label class="inline-label">Новый пароль <input type="password" name="new_pass" minlength="6" autocomplete="new-password" required></label>
			<label class="inline-label">Ещё раз <input type="password" name="new_pass2" minlength="6" autocomplete="new-password" required></label>
			<button class="btn" type="submit">Сменить пароль</button>
		</form>
	</div>
</div>

<?php admin_layout_end(); ?>
