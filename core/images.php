<?php
// OpenCat — обработка изображений через GD: ресайз, миниатюры, WebP-копии

function img_allowed(string $tmp): bool {
	$info = @getimagesize($tmp);
	return (bool)$info && in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true);
}

function img_load(string $file) {
	$data = @file_get_contents($file);
	if ($data === false) return null;
	return @imagecreatefromstring($data);
}

function img_resize($im, int $w, int $h) {
	$dst = imagecreatetruecolor(max(1, $w), max(1, $h));
	imagealphablending($dst, false);
	imagesavealpha($dst, true);
	imagefilledrectangle($dst, 0, 0, $w, $h, imagecolorallocatealpha($dst, 0, 0, 0, 127));
	imagecopyresampled($dst, $im, 0, 0, 0, 0, $w, $h, imagesx($im), imagesy($im));
	return $dst;
}

function img_has_alpha($im): bool {
	if (imagecolortransparent($im) !== -1) return true;
	$w = imagesx($im); $h = imagesy($im);
	foreach ([[0, 0], [$w - 1, 0], [0, $h - 1], [$w - 1, $h - 1], [(int)($w / 2), (int)($h / 2)]] as $pt) {
		$c = imagecolorat($im, min($w - 1, max(0, $pt[0])), min($h - 1, max(0, $pt[1])));
		if (($c >> 24) & 0x7F) return true;
	}
	return false;
}

function imagewebp_safe($im, string $path, int $quality): bool {
	return function_exists('imagewebp') ? @imagewebp($im, $path, $quality) : false;
}

/** Повернуть JPEG по EXIF-ориентации (если есть расширение exif) */
function img_apply_orientation($im, string $file, int $type) {
	if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) return $im;
	$exif = @exif_read_data($file);
	$o = (int)($exif['Orientation'] ?? 0);
	if ($o < 2) return $im;
	$deg = [2 => 0, 3 => 180, 4 => 180, 5 => 90, 6 => 90, 7 => 270, 8 => 270][$o] ?? 0;
	$flip = in_array($o, [2, 4, 5, 7], true);
	if ($deg !== 0) {
		$r = @imagerotate($im, $deg, 0);
		if ($r) { imagedestroy($im); $im = $r; }
	}
	if ($flip && function_exists('imageflip')) @imageflip($im, IMG_FLIP_HORIZONTAL);
	return $im;
}

/**
 * Обработка загруженного файла:
 * большой вариант до 1600px, миниатюра до 400px, WebP-копии обоих.
 * Возвращает имя файла в uploads (например 20250101-a1b2.jpg) или null.
 */
function img_process(string $tmp, int $maxMain = 1600, int $maxThumb = 400): ?string {
	if (!img_allowed($tmp)) return null;
	if (@filesize($tmp) > 20 * 1024 * 1024) return null; // защита от гигантских файлов

	// проверяем размеры ДО декодирования — иначе «бомба декомпрессии» съест память
	$info = @getimagesize($tmp);
	if (!$info || (int)$info[0] < 1 || (int)$info[1] < 1) return null;
	if ((int)$info[0] * (int)$info[1] > 16000000 || (int)$info[0] > 8000 || (int)$info[1] > 8000) return null;

	$im = img_load($tmp);
	if (!$im) return null;
	$im = img_apply_orientation($im, $tmp, (int)$info[2]);

	$name = date('Ymd') . '-' . bin2hex(random_bytes(5));
	$dir = ROOT . '/uploads';
	$tdir = ROOT . '/uploads/th';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	if (!is_dir($tdir)) @mkdir($tdir, 0755, true);
	if (!is_dir($dir) || !is_writable($dir) || !is_dir($tdir) || !is_writable($tdir)) {
		imagedestroy($im);
		return null;
	}

	$w = imagesx($im); $h = imagesy($im);

	$k = max($w, $h) > $maxMain ? $maxMain / max($w, $h) : 1;
	$main = $k < 1 ? img_resize($im, (int)round($w * $k), (int)round($h * $k)) : $im;
	$kt = max($w, $h) > $maxThumb ? $maxThumb / max($w, $h) : 1;
	$thumb = img_resize($im, (int)round($w * $kt), (int)round($h * $kt));

	$ext = img_has_alpha($im) ? 'png' : 'jpg';
	$file = $name . '.' . $ext;

	$ok = $ext === 'png'
		? (@imagepng($main, "$dir/$file", 6) && @imagepng($thumb, "$tdir/$file", 6))
		: (@imagejpeg($main, "$dir/$file", 82) && @imagejpeg($thumb, "$tdir/$file", 82));
	if (!$ok) {
		@unlink("$dir/$file");
		@unlink("$tdir/$file");
		if ($main !== $im) imagedestroy($main);
		imagedestroy($thumb);
		imagedestroy($im);
		return null;
	}
	imagewebp_safe($main, "$dir/$name.webp", 82);
	imagewebp_safe($thumb, "$tdir/$name.webp", 80);

	if ($main !== $im) imagedestroy($main);
	imagedestroy($thumb);
	imagedestroy($im);
	return $file;
}

/** Несколько файлов из <input type="file" multiple name="imgs[]"> */
function img_multi(array $files): array {
	$out = [];
	if (empty($files['name']) || !is_array($files['name'])) return $out;
	foreach ($files['name'] as $i => $n) {
		if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
		$tmp = $files['tmp_name'][$i] ?? '';
		if ($tmp && is_uploaded_file($tmp)) {
			$r = img_process($tmp);
			if ($r) $out[] = $r;
		}
	}
	return $out;
}

/** Удалить все файлы одного изображения (основной, webp, миниатюры) */
function img_unlink(?string $file): void {
	if (!$file || strpos($file, '/') !== false || strpos($file, '\\') !== false) return;
	$base = pathinfo($file, PATHINFO_FILENAME);
	foreach ([
		ROOT . '/uploads/' . $file,
		ROOT . '/uploads/' . $base . '.webp',
		ROOT . '/uploads/th/' . $file,
		ROOT . '/uploads/th/' . $base . '.webp',
	] as $f) {
		if (is_file($f)) @unlink($f);
	}
}

/**
 * Значение картинки — файл поставки (assets/demo/...), а не имя в uploads.
 * Такие картинки не копируются в uploads: они уже лежат в поставке и
 * обновляются вместе с сайтом.
 */
function img_is_asset(?string $file): bool {
	// допускаем одну подпапку: assets/demo/box-001.jpg или assets/demo/bf/name.jpg
	return (bool)preg_match('#^assets/demo/(?:[A-Za-z0-9._-]+/)?[A-Za-z0-9._-]+\.(jpe?g|png|webp|gif)$#i', (string)$file);
}

/**
 * HTML <picture> с WebP-версией и ленивой загрузкой.
 * $file — имя из uploads или путь вида assets/demo/box-001.jpg;
 * $thumb — использовать миниатюру (для файлов поставки миниатюр нет — отдаём оригинал).
 */
function img_tag(?string $file, bool $thumb = false, string $alt = '', string $class = ''): string {
	if (!$file) return '';
	$cls = $class !== '' ? ' class="' . e($class) . '"' : '';
	// путь всегда от корня сайта: в админке base() указывает на /admin,
	// и картинки искались бы в /admin/uploads/...
	$root = root_base();

	// картинка из поставки: без копий и без миниатюр
	if (img_is_asset($file)) {
		$s = '<picture>';
		$webp = preg_replace('/\.[a-z0-9]+$/i', '.webp', $file);
		if (is_file(ROOT . '/' . $webp)) {
			$s .= '<source type="image/webp" srcset="' . e($root . '/' . $webp) . '">';
		}
		$s .= '<img src="' . e($root . '/' . $file) . '" alt="' . e($alt) . '" loading="lazy" decoding="async"' . $cls . '></picture>';
		return $s;
	}

	if (strpos($file, '/') !== false || strpos($file, '\\') !== false || strpos($file, "..") !== false) return '';
	$dir = $thumb ? 'uploads/th/' : 'uploads/';
	$base = pathinfo($file, PATHINFO_FILENAME);
	$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
	$src = $root . '/' . $dir . $base . '.' . $ext;
	// миниатюры может не быть (старые загрузки, недоступная для записи папка th)
	// — тогда показываем полное изображение, браузер уменьшит его сам
	if ($thumb && !is_file(ROOT . '/' . $dir . $base . '.' . $ext) && !is_file(ROOT . '/' . $dir . $base . '.webp')) {
		$dir = 'uploads/';
		$src = $root . '/' . $dir . $base . '.' . $ext;
	}
	$s = '<picture>';
	if (is_file(ROOT . '/' . $dir . $base . '.webp')) {
		$s .= '<source type="image/webp" srcset="' . e($root . '/' . $dir . $base . '.webp') . '">';
	}
	$s .= '<img src="' . e($src) . '" alt="' . e($alt) . '" loading="lazy" decoding="async"' . $cls . '></picture>';
	return $s;
}
