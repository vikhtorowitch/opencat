<?php
// OpenCat — файловый кэш страниц (для слабого хостинга)

function cache_enabled(): bool {
	$dir = ROOT . '/cache/pages';
	return setting('cache_enabled', '1') === '1' && is_dir($dir) && is_writable($dir);
}

/**
 * Отпечаток шаблонов и статики. Входит в ключ кэша страниц, поэтому правка
 * шаблона/CSS/иконки автоматически сбрасывает устаревшие страницы —
 * не нужно вручную чистить кэш после обновления файлов.
 */
function cache_fingerprint(): string {
	static $fp = null;
	if ($fp !== null) return $fp;
	$max = 0;
	foreach (['/templates/*.php', '/templates/*/*.php', '/templates/*/*.css', '/templates/*/manifest.json', '/assets/*.css', '/assets/*.ico', '/assets/*.png', '/assets/*.svg', '/core/theme.php'] as $g) {
		foreach (glob(ROOT . $g) ?: [] as $f) {
			$m = @filemtime($f);
			if ($m !== false && $m > $max) $max = $m;
		}
	}
	$fp = (string)$max . '|' . (function_exists('theme_name') ? theme_name() : '');
	return $fp;
}

function cache_get(string $key): ?string {
	$f = ROOT . '/cache/pages/' . md5($key) . '.html';
	if (!is_file($f)) return null;
	$ttl = max(60, (int)setting('cache_ttl', '3600'));
	if (filemtime($f) < time() - $ttl) { @unlink($f); return null; }
	$c = file_get_contents($f);
	return $c === false ? null : $c;
}

function cache_set(string $key, string $html): void {
	@file_put_contents(ROOT . '/cache/pages/' . md5($key) . '.html', $html, LOCK_EX);
}

/** Полная очистка кэша (вызывается после любого сохранения в админке) */
function cache_clear(): void {
	foreach (glob(ROOT . '/cache/pages/*.html') ?: [] as $f) @unlink($f);
	@unlink(ROOT . '/cache/sitemap.xml');
	// сброс кэша настроек: важно после восстановления БД из SQL-дампа
	@unlink(ROOT . '/cache/settings.php');
}

/**
 * Обслуживание кэша: удаляет просроченные страницы и ограничивает их количество.
 * Вызывается изредка (вероятностно), чтобы не делать glob на каждый запрос.
 */
function cache_gc(int $max = 2000): void {
	$dir = ROOT . '/cache/pages';
	if (!is_dir($dir)) return;
	$ttl = max(60, (int)setting('cache_ttl', '3600'));
	$now = time();
	$kept = [];
	foreach (glob($dir . '/*.html') ?: [] as $f) {
		$m = @filemtime($f);
		if ($m === false) continue;
		if ($m < $now - $ttl) { @unlink($f); continue; }
		$kept[$f] = $m;
	}
	if (count($kept) > $max) {
		asort($kept); // от старых к новым
		$excess = count($kept) - $max;
		foreach (array_keys($kept) as $f) {
			if ($excess-- <= 0) break;
			@unlink($f);
		}
	}
}
