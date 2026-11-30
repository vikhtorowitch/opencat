<?php
// OpenCat — единая точка входа (фронт-контроллер)

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('ROOT', __DIR__);

if (!is_file(ROOT . '/config.php')) {
	header('Location: install.php');
	exit;
}

require ROOT . '/core/db.php';
if (!empty(config()['debug'])) ini_set('display_errors', '1');

require ROOT . '/core/functions.php';
require ROOT . '/core/cache.php';
require ROOT . '/core/images.php';
require ROOT . '/core/cart.php';
require ROOT . '/core/seo.php';
require ROOT . '/core/render.php';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
session_start();
load_settings();

$GLOBALS['nocache'] = false;
$path = current_path();

// Редиректы из админки
if ($path !== '/' && $path !== '/install.php') apply_redirects();

$qs = $_SERVER['QUERY_STRING'] ?? '';
$cacheKey = $path . ($qs !== '' ? '?' . $qs : '');
$mayCache = cache_enabled()
	&& $_SERVER['REQUEST_METHOD'] === 'GET'
	&& empty($_COOKIE['cart_id'])
	&& empty($_SESSION['flash']);

if ($mayCache) {
	$hit = cache_get($cacheKey);
	if ($hit !== null) { echo $hit; exit; }
}

ob_start();
route_dispatch($path);
$out = ob_get_clean();

if ($mayCache && !$GLOBALS['nocache'] && http_response_code() === 200) {
	cache_set($cacheKey, $out);
}
echo $out;
