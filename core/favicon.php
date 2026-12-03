<?php
// OpenCat — favicon: иконка сайта (по умолчанию — assets/favicon.ico, можно заменить в настройках)

/** Имя файла своей иконки из настроек */
function favicon_setting(): string {
	return trim(setting('favicon'));
}

/** Путь к файлу иконки: своя из uploads или дефолтная из assets */
function favicon_path(): string {
	$f = favicon_setting();
	if ($f !== '' && strpos($f, '/') === false && strpos($f, '\\') === false && is_file(ROOT . '/uploads/' . $f)) {
		return ROOT . '/uploads/' . $f;
	}
	return ROOT . '/assets/favicon-site.ico';
}

function favicon_is_custom(): bool {
	$f = favicon_setting();
	return $f !== '' && is_file(ROOT . '/uploads/' . $f);
}

/** MIME по расширению */
function favicon_mime(string $path): string {
	$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
	$map = ['svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'gif' => 'image/gif'];
	return $map[$ext] ?? 'image/png';
}

/** Публичный URL иконки с версией для сброса кэша браузера */
function favicon_url(): string {
	$p = favicon_path();
	$v = favicon_version($p);
	// адрес всегда от корня сайта: в админке base() указывает на /admin
	if (favicon_is_custom()) return root_base() . '/uploads/' . favicon_setting() . '?v=' . $v;
	return root_base() . '/assets/favicon-site.ico?v=' . $v;
}

/** Версия файла: время изменения + размер (меняется при любой замене) */
function favicon_version(string $path): string {
	clearstatcache(true, $path);
	$m = (int)(@filemtime($path) ?: 0);
	$s = (int)(@filesize($path) ?: 0);
	return substr(md5($m . '-' . $s), 0, 8);
}

/**
 * Иконка сайта с учётом набора шаблонов: своя из uploads, затем favicon.ico
 * активного набора, затем общая из assets. Так набор может принести свой знак,
 * не трогая файлы других наборов.
 */
function site_favicon_url(): string {
	if (favicon_is_custom()) return favicon_url();
	$own = theme_dir() . '/favicon.ico';
	if (is_file($own) && function_exists('theme_asset_url')) return theme_asset_url('favicon.ico');
	return favicon_url();
}

/** MIME иконки сайта (в паре с site_favicon_url) */
function site_favicon_mime(): string {
	if (favicon_is_custom()) return favicon_mime(favicon_path());
	$own = theme_dir() . '/favicon.ico';
	return is_file($own) ? 'image/x-icon' : favicon_mime(favicon_path());
}

/**
 * Иконка админки: всегда знак OpenCat (котик), независимо от иконки сайта.
 * Своя иконка сайта и иконка набора здесь намеренно игнорируются, чтобы
 * панель управления нельзя было спутать с публичным сайтом.
 */
function admin_favicon_url(): string {
	$p = ROOT . '/assets/favicon.ico';
	return root_base() . '/assets/favicon.ico?v=' . favicon_version($p);
}

/** MIME иконки админки */
function admin_favicon_mime(): string {
	return 'image/x-icon';
}

/** PNG 180×180 для apple-touch-icon: своя иконка, знак набора или логотип CMS по умолчанию */
function favicon_apple_url(): string {
	if (!favicon_is_custom()) {
		$own = theme_dir() . '/logo-180.png';
		if (is_file($own) && function_exists('theme_asset_url')) return theme_asset_url('logo-180.png');
		$p = ROOT . '/assets/logo-site-180.png';
		return is_file($p) ? root_base() . '/assets/logo-site-180.png?v=' . favicon_version($p) : '';
	}
	$f = favicon_setting();
	$base = pathinfo($f, PATHINFO_FILENAME);
	$apple = $base . '-180.png';
	if (!is_file(ROOT . '/uploads/' . $apple)) return '';
	return root_base() . '/uploads/' . $apple . '?v=' . favicon_version(ROOT . '/uploads/' . $apple);
}

/** Удалить свою иконку (вернуться к дефолтной) */
function favicon_remove(): void {
	$f = favicon_setting();
	if ($f !== '' && strpos($f, '/') === false && strpos($f, '\\') === false) {
		$base = pathinfo($f, PATHINFO_FILENAME);
		foreach ([$f, $base . '-180.png'] as $n) {
			$p = ROOT . '/uploads/' . $n;
			if (is_file($p)) @unlink($p);
		}
	}
	setting_save('favicon', '');
}

/**
 * Сохранить загруженную иконку. Возвращает имя файла в uploads или null.
 * SVG и ICO сохраняются как есть, растровые — обрезаются в квадрат и уменьшаются до 64×64 (+180).
 */
function favicon_save(array $file): ?string {
	$tmp = (string)($file['tmp_name'] ?? '');
	if ($tmp === '' || !is_uploaded_file($tmp)) return null;
	if (@filesize($tmp) > 2 * 1024 * 1024) return null;

	$head = (string)@file_get_contents($tmp, false, null, 0, 1024);
	$isSvg = stripos($head, '<svg') !== false;
	$name = 'favicon-' . bin2hex(random_bytes(4));

	// SVG — просто копируем (масштабируется без потерь)
	if ($isSvg) {
		$dst = ROOT . '/uploads/' . $name . '.svg';
		if (@copy($tmp, $dst)) return $name . '.svg';
		return null;
	}

	// ICO — сохраняем как есть
	if (substr($head, 0, 4) === "\x00\x00\x01\x00") {
		$dst = ROOT . '/uploads/' . $name . '.ico';
		if (@copy($tmp, $dst)) return $name . '.ico';
		return null;
	}

	// растр: квадрат 64 и 180
	$info = @getimagesize($tmp);
	if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) return null;
	$im = @imagecreatefromstring((string)@file_get_contents($tmp));
	if (!$im) return null;

	$w = imagesx($im);
	$h = imagesy($im);
	$side = min($w, $h);
	$srcX = (int)(($w - $side) / 2);
	$srcY = (int)(($h - $side) / 2);

	$ok = true;
	foreach ([64 => '', 180 => '-180'] as $size => $suffix) {
		$dst = imagecreatetruecolor($size, $size);
		imagealphablending($dst, false);
		imagesavealpha($dst, true);
		imagefilledrectangle($dst, 0, 0, $size, $size, imagecolorallocatealpha($dst, 0, 0, 0, 127));
		imagecopyresampled($dst, $im, 0, 0, $srcX, $srcY, $size, $size, $side, $side);
		if (!@imagepng($dst, ROOT . '/uploads/' . $name . $suffix . '.png', 6)) $ok = false;
		imagedestroy($dst);
	}
	imagedestroy($im);
	if (!$ok) {
		@unlink(ROOT . '/uploads/' . $name . '.png');
		@unlink(ROOT . '/uploads/' . $name . '-180.png');
		return null;
	}
	return $name . '.png';
}

/** Отдать /favicon.ico (браузеры запрашивают его автоматически) */
function render_favicon(): void {
	global $nocache;
	$nocache = true;
	$p = favicon_path();
	if (!is_file($p)) { http_response_code(404); exit; }

	$mtime = (int)(@filemtime($p) ?: time());
	$etag = '"' . favicon_version($p) . '"';

	// не кэшируем надолго: иконку меняют, а браузеры держат её очень упорно
	header('Cache-Control: public, max-age=600, must-revalidate');
	header('ETag: ' . $etag);
	header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

	$inm = (string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '');
	$ims = (string)($_SERVER['HTTP_IF_MODIFIED_SINCE'] ?? '');
	if ($inm !== '' ? trim($inm) === $etag : ($ims !== '' && @strtotime($ims) >= $mtime)) {
		http_response_code(304);
		exit;
	}

	header('Content-Type: ' . favicon_mime($p));
	header('Content-Length: ' . filesize($p));
	readfile($p);
	exit;
}
