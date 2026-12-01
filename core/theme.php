<?php
// OpenCat — наборы шаблонов (тем): выбор активного набора, манифесты, файлы
//
// Набор — папка внутри templates/ с файлами разметки, style.css и манифестом
// manifest.json. Активный набор хранится в настройке `theme`.

/** Набор, который используется, если настройка пуста или указывает на несуществующий */
const THEME_FALLBACK = 'boxes_black';

/** Файлы, которые обязаны быть в наборе (иначе набор нельзя включить) */
function theme_required_files(): array {
	return [
		'layout.php', 'home.php', 'category.php', 'product.php', 'cart.php',
		'contacts.php', 'callback.php', 'page.php', 'news.php', 'news_item.php',
		'search.php', '404.php', 'filter.php', 'style.css',
	];
}

/** Допустимое имя набора/файла (защита от выхода из папки) */
function theme_slug_ok(string $slug): bool {
	return (bool)preg_match('/^[a-z0-9][a-z0-9_\-]{0,40}$/', $slug);
}

function theme_file_ok(string $file): bool {
	return (bool)preg_match('/^[A-Za-z0-9_\-]+\.(php|css|json)$/', $file);
}

/** Список наборов: slug => манифест. Сортировка по названию. */
function theme_sets(): array {
	if (isset($GLOBALS['__theme_sets'])) return $GLOBALS['__theme_sets'];
	$sets = [];
	foreach (glob(ROOT . '/templates/*/manifest.json') ?: [] as $mf) {
		$slug = basename(dirname($mf));
		if (!theme_slug_ok($slug)) continue;
		$m = theme_manifest($slug);
		if (!$m) continue;
		$sets[$slug] = $m;
	}
	uasort($sets, function ($a, $b) {
		return strcasecmp((string)$a['name'], (string)$b['name']);
	});
	return $GLOBALS['__theme_sets'] = $sets;
}

/** Манифест набора (или пустой массив) */
function theme_manifest(string $slug): array {
	if (!theme_slug_ok($slug)) return [];
	$f = ROOT . '/templates/' . $slug . '/manifest.json';
	if (!is_file($f)) return [];
	$raw = @file_get_contents($f);
	$m = json_decode((string)$raw, true);
	if (!is_array($m)) return [];
	$out = [
		'name' => trim((string)($m['name'] ?? '')) ?: $slug,
		'description' => trim((string)($m['description'] ?? '')),
		'version' => trim((string)($m['version'] ?? '')),
		'author' => trim((string)($m['author'] ?? '')),
		'slug' => $slug,
	];
	return $out;
}

/** Существует ли набор и хватает ли в нём файлов для работы сайта */
function theme_valid(string $slug): bool {
	$cache = $GLOBALS['__theme_valid'] ?? [];
	if (array_key_exists($slug, $cache)) return $cache[$slug];
	$ok = false;
	if (theme_slug_ok($slug)) {
		$dir = ROOT . '/templates/' . $slug;
		if (is_dir($dir)) {
			$ok = true;
			foreach (theme_required_files() as $f) {
				if (!is_file($dir . '/' . $f)) { $ok = false; break; }
			}
		}
	}
	$cache[$slug] = $ok;
	$GLOBALS['__theme_valid'] = $cache;
	return $ok;
}

/** Активный набор */
function theme_name(): string {
	if (isset($GLOBALS['__theme_name'])) return $GLOBALS['__theme_name'];
	$set = setting('theme', THEME_FALLBACK);
	if (!theme_valid($set)) $set = THEME_FALLBACK;
	if (!theme_valid($set)) {
		// базовый набор тоже сломан — берём первый рабочий из найденных
		foreach (array_keys(theme_sets()) as $slug) {
			if (theme_valid($slug)) { $set = $slug; break; }
		}
	}
	return $GLOBALS['__theme_name'] = $set;
}

/** Сбросить внутренние кэши набора (после смены активного набора) */
function theme_reset(): void {
	unset($GLOBALS['__theme_name'], $GLOBALS['__theme_sets'], $GLOBALS['__theme_valid']);
}

/** Папка активного набора */
function theme_dir(): string {
	return ROOT . '/templates/' . theme_name();
}

/** Путь к файлу набора (с откатом на базовый набор, если файла нет) */
function theme_path(string $file): string {
	$p = theme_dir() . '/' . $file;
	if (is_file($p)) return $p;
	$fallback = ROOT . '/templates/' . THEME_FALLBACK . '/' . $file;
	return is_file($fallback) ? $fallback : $p;
}

/** Публичный адрес CSS активного набора (отдаётся через /theme.css) */
function theme_css_url(): string {
	$f = theme_path('style.css');
	$v = is_file($f) ? (int)@filemtime($f) : 1;
	return url('/theme.css') . '?v=' . $v;
}

/** Включить набор. Возвращает false, если набор неполный. */
function theme_activate(string $slug): bool {
	if (!theme_valid($slug)) return false;
	setting_save('theme', $slug);
	theme_reset();
	cache_clear();
	return true;
}
