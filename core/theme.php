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

/** Публичный адрес картинки темы: своя из templates/<набор>/ или общая из assets/ */
function theme_asset_url(string $name): string {
	$name = basename($name);
	$own = theme_dir() . '/' . $name;
	if (is_file($own)) {
		return root_base() . '/theme-asset/' . rawurlencode(theme_name()) . '/' . rawurlencode($name)
			. '?v=' . favicon_version($own);
	}
	return root_base() . '/assets/' . rawurlencode($name);
}

/** Отдать картинку активного набора: /theme-asset/<набор>/<файл> */
function render_theme_asset(string $slug, string $file): void {
	global $nocache;
	$nocache = true;
	$file = basename($file);
	$ok = theme_slug_ok($slug) && $slug === theme_name()
		&& (bool)preg_match('/^[A-Za-z0-9_\-]+\.(png|jpe?g|webp|ico)$/i', $file);
	$path = $ok ? ROOT . '/templates/' . $slug . '/' . $file : '';
	if (!$ok || !is_file($path)) {
		http_response_code(404);
		header('Content-Type: text/plain; charset=utf-8');
		echo 'not found';
		return;
	}
	header('Content-Type: ' . favicon_mime($path));
	header('Cache-Control: public, max-age=86400');
	header('ETag: "' . favicon_version($path) . '"');
	readfile($path);
}

/** Публичный адрес CSS активного набора.
 *  CSS копируется в реальный файл (assets/style.css), поэтому отдаётся на любом
 *  сервере — без зависимости от mod_rewrite. Если assets недоступен на запись,
 *  используется uploads/theme.css; последний откат — виртуальный /theme.css. */
function theme_css_url(): string {
	// путь от корня сайта: в админке url() дал бы /admin/assets/style.css
	$root = root_base();
	$f = theme_css_publish();
	if ($f !== null) {
		// версия = набор + время + размер: смена набора или правка CSS дают новый адрес
		$v = substr(md5(theme_name() . ':' . (int)@filemtime($f) . ':' . (int)@filesize($f)), 0, 10);
		return $root . theme_css_rel($f) . '?v=' . $v;
	}
	$src = theme_path('style.css');
	return $root . '/theme.css?v=' . (is_file($src) ? (int)@filemtime($src) : 1);
}

/** Куда можно положить CSS темы (по приоритету) */
function theme_css_candidates(): array {
	return [ROOT . '/assets/style.css', ROOT . '/uploads/theme.css'];
}

/** Каталог, куда CSS темы реально записан (или null) */
function theme_css_dst(): ?string {
	foreach (theme_css_candidates() as $dst) {
		if (is_file($dst)) return $dst;
	}
	return null;
}

/** Путь к файлу без префикса ROOT — для ссылки в браузере */
function theme_css_rel(string $file): string {
	$root = str_replace('\\', '/', ROOT);
	return substr(str_replace('\\', '/', $file), strlen($root));
}

/** Служебная метка рядом с опубликованным CSS: какой набор и какая версия */
function theme_css_marker(string $dst): string {
	return $dst . '.src';
}

/**
 * Обновить файл CSS из активного набора, если он устарел или сменился набор.
 * Метка рядом с файлом хранит «набор:mtime», поэтому сравнение не путает
 * разные наборы с одинаковыми датами. Возвращает путь или null.
 */
function theme_css_publish(bool $force = false): ?string {
	$src = theme_path('style.css');
	if (!is_file($src)) return null;
	$sm = (int)@filemtime($src);
	$stamp = theme_name() . ':' . $sm;
	$css = null;

	foreach (theme_css_candidates() as $dst) {
		$marker = theme_css_marker($dst);
		if (!$force && is_file($dst) && is_file($marker)
			&& trim((string)@file_get_contents($marker)) === $stamp) {
			return $dst;
		}
		if ($css === null) {
			$css = @file_get_contents($src);
			if ($css === false) return null;
		}
		$tmp = $dst . '.' . bin2hex(random_bytes(4)) . '.tmp';
		if (@file_put_contents($tmp, $css, LOCK_EX) === false) continue;
		if (!@rename($tmp, $dst)) {
			@unlink($tmp);
			continue;
		}
		@file_put_contents($marker, $stamp, LOCK_EX);
		return $dst;
	}
	return null;
}

/** Включить набор. Возвращает false, если набор неполный. */
function theme_activate(string $slug): bool {
	if (!theme_valid($slug)) return false;
	setting_save('theme', $slug);
	theme_reset();
	theme_css_publish(true);
	cache_clear();
	return true;
}
