<?php
// OpenCat — обновление установленного сайта: версии, миграции, архив релиза
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'view');

// Скачивание журнала обновления (папка backups/ закрыта от прямого доступа)
if ($a === 'log') {
	$name = basename((string)($_GET['file'] ?? ''));
	if (!preg_match('#^update-[A-Za-z0-9._\-]+\.log$#', $name) || !is_file(ROOT . '/backups/' . $name)) {
		http_response_code(404);
		exit('Журнал не найден');
	}
	header('Content-Type: text/plain; charset=utf-8');
	header('Content-Disposition: attachment; filename="' . $name . '"');
	header('Content-Length: ' . filesize(ROOT . '/backups/' . $name));
	readfile(ROOT . '/backups/' . $name);
	exit;
}

$report = null;

if (is_post()) {
	check_csrf();

	if ($a === 'run') {
		$report = update_run(true);
		flash(
			$report['ok']
				? 'Обновление применено: версия ' . $report['version']
				: 'Обновление завершилось с ошибкой — смотрите журнал ниже',
			$report['ok'] ? 'ok' : 'err'
		);
	}

	if ($a === 'upload') {
		$file = $_FILES['pkg'] ?? null;
		$overwrite = !empty($_POST['overwrite_templates']);
		$force = !empty($_POST['force']);
		$err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
		if (!$file || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) {
			$msg = $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE
				? 'Архив больше лимита загрузки на сервере (' . ini_get('upload_max_filesize') . ')'
				: 'Выберите ZIP-архив релиза';
			flash($msg, 'err');
		} else {
			$report = update_from_zip((string)$file['tmp_name'], $overwrite, $force);
			if ($report['ok']) {
				flash('Обновление установлено: версия ' . $report['version']);
			} else {
				flash('Не удалось обновить: ' . ($report['error'] !== '' ? $report['error'] : 'смотрите журнал'), 'err');
			}
		}
	}

	if ($a === 'hide_report') {
		unset($_SESSION['update_report']);
		redirect('update.php');
	}

	if ($report !== null) $_SESSION['update_report'] = $report;
	redirect('update.php');
}

// отчёт последнего обновления показываем один раз
if (!empty($_SESSION['update_report'])) {
	$report = $_SESSION['update_report'];
	unset($_SESSION['update_report']);
}

admin_layout_start('Обновление', 'update');

$info = app_info();
$installed = app_version_installed();
$need = update_needed();
$checks = update_checks();
$schemaNow = schema_current();
$schemaMax = schema_target();
?>

<div class="panel">
	<h2>Версии</h2>
	<div class="ver-grid">
		<div class="ver-card">
			<span class="ver-label">Версия в файлах</span>
			<strong><?= e($info['version']) ?></strong>
			<?php if ($info['date'] !== ''): ?><span class="muted">от <?= e($info['date']) ?></span><?php endif; ?>
		</div>
		<div class="ver-card">
			<span class="ver-label">Установленная версия</span>
			<strong><?= $installed !== '' ? e($installed) : '—' ?></strong>
			<span class="muted"><?= setting('app_updated_at') !== '' ? 'обновлено ' . e(substr((string)setting('app_updated_at'), 0, 16)) : 'ещё не записана' ?></span>
		</div>
		<div class="ver-card">
			<span class="ver-label">Схема БД</span>
			<strong><?= $schemaNow ?> / <?= $schemaMax ?></strong>
			<span class="muted"><?= $schemaNow >= $schemaMax ? 'актуальна' : 'нужны миграции' ?></span>
		</div>
		<div class="ver-card">
			<span class="ver-label">Состояние</span>
			<strong class="<?= $need ? 'ver-warn' : 'ver-ok' ?>"><?= $need ? 'Требуется обновление' : 'Актуально' ?></strong>
			<span class="muted"><?= $need ? 'файлы или схема новее установленного' : 'версии совпадают' ?></span>
		</div>
	</div>
	<?php if ($info['notes'] !== ''): ?><p class="muted mt-10">Что нового: <?= e($info['notes']) ?></p><?php endif; ?>
</div>

<?php if ($need): ?>
<div class="panel">
	<h2>Завершить обновление</h2>
	<p class="muted">Файлы уже загружены на сервер (по FTP или из архива ниже). Кнопка применит миграции БД,
	обновит CSS активного набора, очистит кэш и запишет установленную версию.</p>
	<form method="post" action="update.php" class="inline-form">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="run">
		<button class="btn btn-pri" type="submit">Применить обновление</button>
	</form>
	<a class="btn" href="backup.php">Сначала сделать бэкап</a>
</div>
<?php endif; ?>

<div class="panel">
	<h2>Загрузить архив обновления</h2>
	<p class="muted">ZIP-архив релиза OpenCat. Перед распаковкой автоматически сохраняется копия текущих
	файлов в <code>backups/</code>. Файлы <code>config.php</code>, <code>uploads/</code>, <code>data/</code>,
	<code>cache/</code> и <code>backups/</code> не затрагиваются.</p>
	<form method="post" action="update.php" enctype="multipart/form-data">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="upload">
		<label>Архив (.zip) <input type="file" name="pkg" accept=".zip,application/zip" required></label>
		<label class="check"><input type="checkbox" name="overwrite_templates" value="1"> Перезаписать шаблоны наборов (по умолчанию ваши правки сохраняются, новые версии файлов кладутся рядом как <code>*.new</code>)</label>
		<label class="check"><input type="checkbox" name="force" value="1"> Переустановить, даже если версия в архиве не новее</label>
		<button class="btn btn-pri" type="submit">Загрузить и обновить</button>
		<p class="muted small">Лимит загрузки на сервере: <?= e(ini_get('upload_max_filesize')) ?>, POST: <?= e(ini_get('post_max_size')) ?>.</p>
	</form>
</div>

<?php if ($report): ?>
<div class="panel">
	<h2>Отчёт об обновлении<?= !empty($report['version']) ? ' до ' . e($report['version']) : '' ?></h2>
	<div class="update-report<?= !empty($report['ok']) ? '' : ' is-error' ?>">
		<?php foreach (($report['lines'] ?? []) as $line): ?>
		<div><?= e($line) ?></div>
		<?php endforeach; ?>
		<?php if (!empty($report['counts'])): $c = $report['counts']; ?>
		<div class="muted">Файлы: добавлено <?= (int)$c['added'] ?>, обновлено <?= (int)$c['updated'] ?>,
			без изменений <?= (int)$c['kept'] ?>, новых версий шаблонов <?= (int)$c['new'] ?>,
			пропущено служебных <?= (int)$c['skipped'] ?>.</div>
		<?php endif; ?>
		<?php if (!empty($report['log']) && is_file($report['log'])): ?>
		<div class="muted">Журнал: <code><?= e(basename($report['log'])) ?></code> в папке <code>backups/</code>.</div>
		<?php endif; ?>
	</div>
	<?php if (!empty($report['backup'])): ?>
	<p class="muted mt-10">Резервная копия файлов: <code><?= e(basename((string)$report['backup'])) ?></code>.
		Скачать её можно в разделе <a href="backup.php">«Бэкап»</a>.</p>
	<?php endif; ?>
	<form method="post" action="update.php" class="inline-form">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="hide_report">
		<button class="btn btn-sm" type="submit">Скрыть отчёт</button>
	</form>
</div>
<?php endif; ?>

<div class="panel">
	<h2>Проверка перед обновлением</h2>
	<table class="checks">
		<thead><tr><th>Что</th><th>Проверка</th><th class="ta-r">Результат</th></tr></thead>
		<tbody>
		<?php $group = ''; foreach ($checks as [$g, $label, $ok, $hint]): ?>
			<?php if ($g !== $group): $group = $g; ?>
			<tr class="check-group"><td colspan="3"><?= e($g) ?></td></tr>
			<?php endif; ?>
			<tr>
				<td><?= e($label) ?></td>
				<td class="muted"><?= $ok ? '' : e($hint) ?></td>
				<td class="ta-r"><span class="<?= $ok ? 'check-ok' : 'check-bad' ?>"><?= $ok ? '✓' : '✕' ?></span></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>

<?php $history = update_history(5); ?>
<div class="panel">
	<h2>Журнал обновлений</h2>
	<?php if ($history): ?>
	<table>
		<thead><tr><th>Файл</th><th>Размер</th><th>Дата</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach ($history as $f): ?>
		<tr>
			<td><code><?= e(basename($f)) ?></code></td>
			<td class="muted"><?= number_format(filesize($f) / 1024, 1) ?> КБ</td>
			<td class="muted"><?= date('d.m.Y H:i', filemtime($f)) ?></td>
			<td class="ta-r"><a class="btn btn-sm" href="update.php?a=log&file=<?= rawurlencode(basename($f)) ?>">Скачать</a></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php else: ?>
	<p class="muted">Обновлений ещё не было.</p>
	<?php endif; ?>
</div>

<?php admin_layout_end(); ?>
