<?php
// OpenCat — дашборд
require __DIR__ . '/_inc.php';

$stats = [
	'products' => (int)qv("SELECT COUNT(*) FROM products"),
	'cats' => (int)qv("SELECT COUNT(*) FROM categories"),
	'pages' => (int)qv("SELECT COUNT(*) FROM pages"),
	'news' => (int)qv("SELECT COUNT(*) FROM news"),
	'orders_new' => (int)qv("SELECT COUNT(*) FROM orders WHERE status='new'"),
	'orders_all' => (int)qv("SELECT COUNT(*) FROM orders"),
	'msg_new' => (int)qv("SELECT COUNT(*) FROM messages WHERE is_read=0"),
];
$recentOrders = q("SELECT * FROM orders ORDER BY id DESC LIMIT 5");
$statusLabels = ['new' => 'Новый', 'process' => 'В обработке', 'done' => 'Выполнен', 'cancel' => 'Отменён'];

admin_layout_start('Дашборд', 'index');
?>

<?php if (is_file(ROOT . '/install.php')): ?>
<div class="flash flash-err"><strong>Безопасность:</strong> удалите файл install.php с сервера — установка завершена.</div>
<?php endif; ?>
<?php if (function_exists('update_needed') && update_needed()): ?>
<div class="flash flash-warn"><strong>Обновление:</strong> файлы сайта новее установленной версии
	(<?= e(app_version_installed() !== '' ? app_version_installed() : 'версия не записана') ?> → <?= e(app_version()) ?>).
	<a href="update.php">Завершить обновление</a>.</div>
<?php endif; ?>
<?php if (setting('site_url') === ''): ?>
<div class="flash flash-warn"><strong>SEO:</strong> укажите адрес сайта в <a href="settings.php">Настройках</a> — это нужно для правильных canonical и sitemap.</div>
<?php endif; ?>

<div class="stat-grid">
	<a class="stat" href="orders.php"><strong><?= $stats['orders_new'] ?></strong><span>новых заказов</span></a>
	<a class="stat" href="messages.php"><strong><?= $stats['msg_new'] ?></strong><span>новых сообщений</span></a>
	<a class="stat" href="catalog.php"><strong><?= $stats['products'] ?></strong><span>товаров</span></a>
	<a class="stat" href="catalog.php"><strong><?= $stats['cats'] ?></strong><span>разделов</span></a>
	<a class="stat" href="pages.php"><strong><?= $stats['pages'] ?></strong><span>страниц</span></a>
	<a class="stat" href="news.php"><strong><?= $stats['news'] ?></strong><span>новостей</span></a>
</div>

<div class="dash-cols">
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
	<div class="panel">
		<h2>Быстрые действия</h2>
		<div class="quick-actions">
			<a class="btn btn-pri" href="catalog.php?a=prod_edit">+ Добавить товар</a>
			<a class="btn" href="catalog.php?a=cat_edit&parent=0">+ Добавить раздел</a>
			<a class="btn" href="pages.php?a=edit">+ Добавить страницу</a>
			<a class="btn" href="news.php?a=edit">+ Добавить новость</a>
		</div>
		<h2>Состояние сайта</h2>
		<p class="muted">Кэш страниц: <?= cache_enabled() ? 'включен' : 'выключен' ?> · PHP <?= PHP_VERSION ?> · БД: <?= db_driver() === 'sqlite' ? 'SQLite' : 'MySQL' ?><?php if (db_prefix() !== ''): ?> · префикс таблиц <code><?= e(db_prefix()) ?></code><?php endif; ?></p>
		<form method="post" action="settings.php?a=clearcache">
			<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
			<button class="btn" type="submit">Очистить кэш сайта</button>
		</form>
	</div>
</div>

<?php admin_layout_end(); ?>
