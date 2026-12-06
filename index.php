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
require ROOT . '/core/theme.php';
require ROOT . '/core/update.php';
require ROOT . '/core/images.php';
require ROOT . '/core/cart.php';
require ROOT . '/core/variants.php';
require ROOT . '/core/params.php';
require ROOT . '/core/mail.php';
require ROOT . '/core/favicon.php';
require ROOT . '/core/seo.php';
require ROOT . '/core/push.php';
require ROOT . '/core/render.php';
require ROOT . '/core/api.php';

security_headers();
fatal_log_register();
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/', 'secure' => $secureCookie]);
session_start();

// 301-нормализация URL (слеш, регистр, page=1) — до чтения настроек и кэша
normalize_request();

load_settings();
ensure_schema();

// CSS активного набора лежит реальным файлом: обновляем его до отдачи страницы,
// в том числе когда сама страница берётся из кэша.
theme_css_publish();

$GLOBALS['nocache'] = false;
$path = current_path();

$qs = $_SERVER['QUERY_STRING'] ?? '';
// отпечаток шаблонов/статики в ключе: правка layout.php или иконки сбрасывает кэш
$cacheKey = $path . ($qs !== '' ? '?' . $qs : '') . '#' . cache_fingerprint();

// Кэшируем только «чистые» URL и постраничную навигацию (?page=N).
// Любые прочие query-параметры (utm, поиск и т.п.) кэш отключают — иначе кэш неограниченно растёт.
$qsCacheable = true;
if ($qs !== '') {
	parse_str($qs, $qp);
	foreach (array_keys($qp) as $k) {
		if ($k !== 'page') { $qsCacheable = false; break; }
	}
}

$mayCache = cache_enabled()
	&& $_SERVER['REQUEST_METHOD'] === 'GET'
	&& empty($_COOKIE['cart_id'])
	&& empty($_SESSION['flash'])
	&& $qsCacheable;

if ($mayCache) {
	$hit = cache_get($cacheKey);
	if ($hit !== null) { echo $hit; exit; }
}

// Редиректы из админки — только когда кэша нет (на изменение редиректов кэш чистится)
if ($path !== '/' && $path !== '/install.php') apply_redirects();

ob_start();
route_dispatch($path);
$out = ob_get_clean();

if ($mayCache && !$GLOBALS['nocache'] && http_response_code() === 200) {
	cache_set($cacheKey, $out);
	if (mt_rand(1, 50) === 1) cache_gc();
}
echo $out;
