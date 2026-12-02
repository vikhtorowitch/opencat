<?php
// OpenCat — сборка архива релиза для обновления установленных сайтов.
//
// Запуск из корня проекта:   php tools/make-release.php
// Результат:                 dist/opencat-<версия>.zip
//
// В архив не попадают данные сайта (config.php, uploads, data, cache, backups),
// сгенерированный CSS темы и служебные файлы разработчика. Версия берётся из
// core/version.php — перед выпуском поднимите её там.

if (PHP_SAPI !== 'cli') {
	http_response_code(403);
	exit('Только для командной строки');
}

define('ROOT', dirname(__DIR__));

$info = require ROOT . '/core/version.php';
$version = (string)($info['version'] ?? '0.0.0');
$date = (string)($info['date'] ?? '');
$outDir = ROOT . '/dist';
if (!is_dir($outDir)) @mkdir($outDir, 0755, true);
$out = $outDir . '/opencat-' . $version . '.zip';
@unlink($out);

/** Что не кладём в архив */
function release_skip(string $rel): bool
{
	$rel = str_replace('\\', '/', $rel);
	foreach (['config.php', '.git', '.opencode', 'data', 'cache', 'backups', 'uploads', 'dist'] as $p) {
		if ($rel === $p || strpos($rel, $p . '/') === 0) return true;
	}
	if ($rel === 'assets/style.css' || $rel === 'assets/style.css.src') return true;
	if (preg_match('#(^|/)(Thumbs\.db|\.DS_Store|desktop\.ini)$#i', $rel)) return true;
	if (preg_match('#^preview-.*\.html$#', $rel)) return true;
	if (preg_match('#\.(tmp|log|bak)$#', $rel)) return true;
	return false;
}

$files = [];
$it = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator(ROOT, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::SELF_FIRST
);
foreach ($it as $file) {
	if (!$file->isFile()) continue;
	$rel = str_replace('\\', '/', substr($file->getPathname(), strlen(ROOT) + 1));
	if (release_skip($rel)) continue;
	$files[] = $rel;
}
sort($files);

if (class_exists('ZipArchive')) {
	$zip = new ZipArchive();
	if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
		fwrite(STDERR, "Не удалось создать архив\n");
		exit(1);
	}
	foreach ($files as $rel) $zip->addFile(ROOT . '/' . $rel, $rel);
	$zip->close();
} elseif (class_exists('PharData')) {
	$phar = new PharData($out);
	foreach ($files as $rel) $phar->addFile(ROOT . '/' . $rel, $rel);
	unset($phar);
} else {
	fwrite(STDERR, "Нет ZipArchive и Phar — соберите архив вручную\n");
	exit(1);
}

echo 'OpenCat ' . $version . ($date !== '' ? ' (' . $date . ')' : '') . "\n";
echo 'Файлов: ' . count($files) . "\n";
echo 'Архив:  ' . $out . ' (' . number_format(filesize($out) / 1024, 1) . " КБ)\n\n";
echo "Как обновить сайт:\n";
echo "  1. Админка → «Бэкап» → скачать копию базы (на всякий случай).\n";
echo "  2. Админка → «Обновление» → загрузить этот архив.\n";
echo "  3. Проверить версии на той же странице и открыть сайт.\n";
echo "Либо распаковать архив поверх сайта по FTP и нажать «Применить обновление».\n";
