<?php
// OpenCat — резервные копии
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'list');

/** Все таблицы БД (при заданном префиксе — только таблицы OpenCat) */
function dump_tables(): array {
	$prefix = db_prefix();
	$out = [];
	if (db_driver() === 'sqlite') {
		foreach (q("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $r) {
			$name = (string)$r['name'];
			if ($prefix === '' || strpos($name, $prefix) === 0) $out[] = $name;
		}
		return $out;
	}
	foreach (q("SHOW TABLES") as $r) {
		$name = (string)reset($r);
		if ($prefix === '' || strpos($name, $prefix) === 0) $out[] = $name;
	}
	return $out;
}

/** SQL-дамп всей БД */
function dump_sql(): string {
	$out = "-- OpenCat backup " . now() . "\n-- Драйвер: " . db_driver() . "\n\n";
	$out .= "SET FOREIGN_KEY_CHECKS=0;\n\n";
	foreach (dump_tables() as $t) {
		$tq = '`' . $t . '`';
		if (db_driver() === 'mysql') {
			$ct = q1("SHOW CREATE TABLE $tq");
			$out .= "DROP TABLE IF EXISTS $tq;\n" . $ct['Create Table'] . ";\n\n";
		} else {
			$ct = q1("SELECT sql FROM sqlite_master WHERE type='table' AND name=?", [$t]);
			$out .= "DROP TABLE IF EXISTS $tq;\n" . $ct['sql'] . ";\n\n";
		}
		foreach (q("SELECT * FROM $tq") as $row) {
			$vals = [];
			foreach (array_values($row) as $v) $vals[] = $v === null ? 'NULL' : db()->quote((string)$v);
			$out .= "INSERT INTO $tq VALUES (" . implode(',', $vals) . ");\n";
		}
		$out .= "\n";
	}
	return $out;
}

function backup_send(string $path, string $mime): void {
	header('Content-Type: ' . $mime);
	header('Content-Disposition: attachment; filename="' . basename($path) . '"');
	header('Content-Length: ' . filesize($path));
	readfile($path);
	exit;
}

// Скачивание ранее созданного бэкапа (папка backups/ закрыта от прямого доступа)
if ($a === 'get') {
	$name = basename((string)($_GET['file'] ?? ''));
	if (!preg_match('#^[A-Za-z0-9._\-]+$#', $name) || !is_file(ROOT . '/backups/' . $name)) {
		http_response_code(404);
		exit('Файл не найден');
	}
	backup_send(ROOT . '/backups/' . $name, substr($name, -4) === '.zip' ? 'application/zip' : 'application/sql');
}

if (is_post()) {
	check_csrf();
	if ($a === 'dump') {
		if (!is_dir(ROOT . '/backups')) @mkdir(ROOT . '/backups', 0755, true);
		$f = 'db-' . date('Ymd-His') . '.sql';
		file_put_contents(ROOT . '/backups/' . $f, dump_sql());
		backup_send(ROOT . '/backups/' . $f, 'application/sql');
	}
	if ($a === 'zip' && class_exists('ZipArchive')) {
		if (!is_dir(ROOT . '/backups')) @mkdir(ROOT . '/backups', 0755, true);
		$f = 'files-' . date('Ymd-His') . '.zip';
		$zip = new ZipArchive();
		$zip->open(ROOT . '/backups/' . $f, ZipArchive::CREATE | ZipArchive::OVERWRITE);
		foreach (['templates', 'assets', 'uploads'] as $dir) {
			foreach (glob(ROOT . '/' . $dir . '/{*,*/*}', GLOB_BRACE) ?: [] as $file) {
				if (is_file($file)) $zip->addFile($file, $dir . '/' . basename($file));
			}
		}
		$zip->addFromString('db-' . date('Ymd-His') . '.sql', dump_sql());
		$zip->close();
		backup_send(ROOT . '/backups/' . $f, 'application/zip');
	}
	if ($a === 'delete') {
		$name = basename((string)($_POST['file'] ?? ''));
		if (preg_match('#^[A-Za-z0-9._\-]+$#', $name) && is_file(ROOT . '/backups/' . $name)) {
			@unlink(ROOT . '/backups/' . $name);
			flash('Бэкап удалён');
		}
		redirect('backup.php');
	}
}

admin_layout_start('Резервные копии', 'backup');
?>
<p class="muted">Делайте бэкап регулярно — особенно перед правкой шаблонов или обновлением сайта. Бэкап сохраняется и в папку <code>backups/</code> на сервере, и скачивается на ваш компьютер.</p>

<div class="panel">
	<h2>Создать копию</h2>
	<form method="post" action="backup.php?a=dump" class="inline-form">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<button class="btn btn-pri" type="submit">Скачать копию базы данных (.sql)</button>
	</form>
	<?php if (class_exists('ZipArchive')): ?>
	<form method="post" action="backup.php?a=zip" class="inline-form">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<button class="btn" type="submit">Скачать всё: шаблоны, стили, фото + база (.zip)</button>
	</form>
	<?php else: ?><p class="muted">На хостинге нет ZipArchive — для копирования файлов используйте файловый менеджер хостинга.</p><?php endif; ?>
</div>

<?php
$baks = glob(ROOT . '/backups/*') ?: [];
usort($baks, fn($x, $y) => filemtime($y) - filemtime($x));
?>
<div class="panel">
	<h2>Копии на сервере (<?= count($baks) ?>)</h2>
	<table>
		<thead><tr><th>Файл</th><th>Размер</th><th>Дата</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($baks as $f):
			$name = basename($f); ?>
		<tr>
			<td><a href="backup.php?a=get&file=<?= rawurlencode($name) ?>"><code><?= e($name) ?></code></a></td>
			<td class="muted"><?= number_format(filesize($f) / 1024, 1) ?> КБ</td>
			<td class="muted"><?= date('d.m.Y H:i', filemtime($f)) ?></td>
			<td class="ta-r">
				<form method="post" class="inline" onsubmit="return confirm('Удалить копию?');">
					<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
					<input type="hidden" name="a" value="delete">
					<input type="hidden" name="file" value="<?= e($name) ?>">
					<button class="btn btn-sm btn-danger" type="submit">Удалить</button>
				</form>
			</td>
		</tr>
		<?php endforeach; ?>
		<?php if (!$baks): ?><tr><td colspan="4" class="muted">Копий пока нет — создайте первую выше.</td></tr><?php endif; ?>
		</tbody>
	</table>
</div>
<?php admin_layout_end(); ?>
