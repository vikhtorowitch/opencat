<?php
// OpenCat — манифест PWA для админки. Отдаётся через PHP: так Content-Type
// правильный на любом сервере, без правки .htaccess/nginx.
require __DIR__ . '/_boot.php';

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');

$base = root_base();
$name = trim(setting('site_name')) !== '' ? setting('site_name') : 'OpenCat';

$manifest = [
	'id' => $base . '/admin/',
	'name' => $name . ' — панель',
	'short_name' => 'OpenCat',
	'description' => 'Панель управления сайтом OpenCat',
	'start_url' => $base . '/admin/',
	'scope' => $base . '/admin/',
	'display' => 'standalone',
	'orientation' => 'portrait-primary',
	'background_color' => '#0f172a',
	'theme_color' => '#0f172a',
	'lang' => 'ru',
	'icons' => [
		[
			'src' => $base . '/assets/pwa-192.png',
			'sizes' => '192x192',
			'type' => 'image/png',
			'purpose' => 'any',
		],
		[
			'src' => $base . '/assets/pwa-512.png',
			'sizes' => '512x512',
			'type' => 'image/png',
			'purpose' => 'any',
		],
		[
			'src' => $base . '/assets/pwa-512.png',
			'sizes' => '512x512',
			'type' => 'image/png',
			'purpose' => 'maskable',
		],
	],
];

echo json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
