<?php
// OpenCat — общая загрузка для админки (без проверки входа)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('ROOT', dirname(__DIR__));

if (!is_file(ROOT . '/config.php')) {
        header('Location: ../install.php');
        exit;
}

require ROOT . '/core/db.php';
if (!empty(config()['debug'])) ini_set('display_errors', '1');

require ROOT . '/core/functions.php';
require ROOT . '/core/cache.php';
require ROOT . '/core/theme.php';
require ROOT . '/core/update.php';
require ROOT . '/core/images.php';
require ROOT . '/core/variants.php';
require ROOT . '/core/params.php';
require ROOT . '/core/mail.php';
require ROOT . '/core/favicon.php';
require ROOT . '/core/seo.php';
require ROOT . '/core/push.php';
require ROOT . '/core/auth.php';
require __DIR__ . '/_perms.php';

security_headers();
fatal_log_register();
// Админка не должна кэшироваться: иначе браузер отдаёт форму со старым
// CSRF-токеном, и сохранение падает с «форма устарела»
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => $secureCookie]);
$GLOBALS['session_ok'] = (bool)@session_start();
load_settings();
ensure_schema();

/** Экранированный вывод в админке */
function a_url(string $file): string {
        return basename($file);
}

/** Открыть сайт (корень, с учётом подкаталога установки) */
function site_root_url(): string {
        $s = rtrim(setting('site_url'), '/');
        return $s !== '' ? $s . '/' : root_base() . '/';
}

// ---------- Оформление админки ----------

/** Простая пагинация для списков в админке */
function admin_pager(int $total, int $page, int $per, string $file, array $params = []): string {
        if ($total <= $per) return '';
        $pages = (int)ceil($total / $per);
        $out = '<nav class="pagination admin-pager">';
        for ($i = 1; $i <= $pages; $i++) {
                $params['page'] = $i;
                $qs = http_build_query(array_filter($params, fn($v) => $v !== ''));
                $out .= $i === $page
                        ? '<span class="pg-cur">' . $i . '</span>'
                        : '<a href="' . e($file . ($qs ? '?' . $qs : '')) . '">' . $i . '</a>';
        }
        return $out . '</nav>';
}


function admin_layout_start(string $title, string $active = ''): void {
        global $ADMIN_USER;
        $flashes = get_flashes();
        $newOrders = 0;
        $newMsgs = 0;
        $updateBadge = 0;
        try {
                $newOrders = admin_can('orders') ? (int)qv("SELECT COUNT(*) FROM orders WHERE status='new'") : 0;
                $newMsgs = admin_can('messages') ? (int)qv("SELECT COUNT(*) FROM messages WHERE is_read=0") : 0;
                if (admin_can('update') && function_exists('update_needed') && update_needed()) $updateBadge = 1;
        } catch (Throwable $e) {}
        $navAll = [
                ['index.php', 'Дашборд', 'index', 0],
                ['catalog.php', 'Каталог товаров', 'catalog', 0],
                ['pages.php', 'Страницы', 'pages', 0],
                ['news.php', 'Новости', 'news', 0],
                ['orders.php', 'Заказы', 'orders', $newOrders],
                ['messages.php', 'Сообщения', 'messages', $newMsgs],
                ['settings.php', 'Настройки', 'settings', 0],
                ['templates.php', 'Наборы шаблонов', 'templates', 0],
                ['api.php', 'API для агентов', 'api', 0],
                ['notifications.php', 'Уведомления', 'notifications', 0],
                ['redirects.php', 'Редиректы', 'redirects', 0],
                ['backup.php', 'Бэкап', 'backup', 0],
                ['update.php', 'Обновление', 'update', $updateBadge],
                ['users.php', 'Пользователи', 'users', 0],
        ];
        // в меню — только разделы, которые этот администратор может открыть
        $nav = array_values(array_filter($navAll, fn($n) => $n[2] === 'index' || admin_can($n[2])));
        ?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — Панель управления</title>
<link rel="icon" href="<?= e(admin_favicon_url()) ?>" type="<?= e(admin_favicon_mime()) ?>">
<link rel="manifest" href="manifest.php?v=<?= (int)(@filemtime(__DIR__ . '/manifest.php') ?: 1) ?>">
<meta name="theme-color" content="#0f172a">
<?php $appleIcon = favicon_apple_url(); if ($appleIcon !== ''): ?><link rel="apple-touch-icon" href="<?= e($appleIcon) ?>"><?php endif; ?>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="OpenCat">
<link rel="stylesheet" href="admin.css?v=<?= (int)(@filemtime(__DIR__ . '/admin.css') ?: 1) ?>">
<script src="editor.js?v=<?= (int)(@filemtime(__DIR__ . '/editor.js') ?: 1) ?>" defer></script>
<script src="admin.js?v=<?= (int)(@filemtime(__DIR__ . '/admin.js') ?: 1) ?>" defer></script>
</head>
<body class="admin-body">
<input type="checkbox" id="admin-nav-toggle" class="admin-nav-toggle" aria-label="Меню">
<header class="admin-topbar">
	<label for="admin-nav-toggle" class="admin-burger" aria-hidden="true"><span></span><span></span><span></span></label>
	<span class="admin-topbar-title"><?= e($title) ?></span>
	<a class="admin-topbar-site" href="<?= e(site_root_url()) ?>" target="_blank">Сайт &rarr;</a>
</header>
<label for="admin-nav-toggle" class="admin-backdrop" aria-hidden="true"></label>
<aside class="admin-side">
        <div class="admin-logo">
                <img src="<?= e(root_base()) ?>/assets/logo.png" alt="" width="28" height="28" class="admin-logo-img">
                <span class="admin-logo-text"><?= e(setting('site_name')) ?><span class="muted">панель</span></span>
                <label for="admin-nav-toggle" class="admin-side-close" aria-hidden="true">&times;</label>
        </div>
        <nav>
                <?php foreach ($nav as [$file, $label, $key, $badge]): ?>
                <a href="<?= e($file) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= e($label) ?><?php if ($badge): ?> <span class="badge"><?= (int)$badge ?></span><?php endif; ?></a>
                <?php endforeach; ?>
        </nav>
        <div class="admin-side-foot">
                <a href="<?= e(site_root_url()) ?>" target="_blank">Открыть сайт &rarr;</a>
                <a href="logout.php">Выйти (<?= e($ADMIN_USER['login'] ?? '') ?>)</a>
                <span class="muted admin-role"><?= e(admin_perms_label()) ?></span>
        </div>
        <div class="admin-side-brand">
                <a href="https://github.com/vikhtorowitch/opencat" target="_blank" rel="noopener" title="OpenCat — лёгкая CMS">
                        <img src="<?= e(root_base()) ?>/assets/logo.png" alt="OpenCat" width="20" height="20" class="admin-brand-img">
                        <span class="admin-brand-text">OpenCat<em>CMS</em></span>
                </a>
        </div>
</aside>
<main class="admin-main">
        <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['t']) ?>"><?= e($f['m']) ?></div>
        <?php endforeach; ?>
        <h1><?= e($title) ?></h1>
<?php
}

function admin_layout_end(): void {
        ?>
</main>
<?php if (function_exists('push_enabled') && push_enabled()): ?>
<script>
// Держим service worker готовым: по нему приходят push-уведомления.
if ('serviceWorker' in navigator) {
	window.addEventListener('load', function () {
		navigator.serviceWorker.register(<?= json_encode(root_base() . '/admin/sw.php') ?>, { scope: <?= json_encode(root_base() . '/admin/') ?> }).catch(function () {});
	});
}
</script>
<?php endif; ?>
</body>
</html><?php
}
