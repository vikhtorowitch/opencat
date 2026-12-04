<?php
// OpenCat — наборы шаблонов: выбор активного набора и редактор его файлов
require __DIR__ . '/_inc.php';

/** Файлы набора, доступные для редактирования (разметка, CSS, манифест) */
function theme_editable_files(string $slug): array {
	$out = [];
	foreach (glob(ROOT . '/templates/' . $slug . '/*') ?: [] as $f) {
		$name = basename($f);
		if (!is_file($f) || !theme_file_ok($name)) continue;
		$out[] = ['name' => $name, 'size' => (int)@filesize($f), 'mtime' => (int)@filemtime($f)];
	}
	usort($out, function ($x, $y) {
		// манифест — первым, дальше php, css
		$rank = function ($n) { return substr($n, -5) === '.json' ? 0 : (substr($n, -4) === '.php' ? 1 : 2); };
		return [$rank($x['name']), $x['name']] <=> [$rank($y['name']), $y['name']];
	});
	return $out;
}

/** Относительный путь файла: templates/<набор>/<файл> */
function theme_rel(string $slug, string $file): string {
	return 'templates/' . $slug . '/' . $file;
}

/** Путь допустим только внутри активного набора */
function theme_rel_valid(string $p): bool {
	if (!preg_match('#^templates/([a-z0-9][a-z0-9_\-]{0,40})/([A-Za-z0-9_\-]+\.(php|css|json))$#', $p, $m)) return false;
	return $m[1] === theme_name() && is_file(ROOT . '/' . $p);
}

$a = $_GET['a'] ?? 'list';

// Путь и содержимое файла для редактора проверяем до вывода шапки админки,
// иначе redirect() после flash() уже не сработает (заголовки отправлены).
$editPath = '';
$editContent = '';
if ($a === 'edit') {
	$editPath = (string)($_GET['f'] ?? '');
	if (!theme_rel_valid($editPath)) {
		flash('Файл не найден в текущем наборе', 'err');
		redirect('templates.php');
	}
	$editContent = (string)file_get_contents(ROOT . '/' . $editPath);
}

if (is_post()) {
	check_csrf();

	if ($a === 'activate') {
		$set = (string)($_POST['set'] ?? '');
		$m = theme_manifest($set);
		if (!theme_valid($set)) {
			flash('Набор не найден или в нём не хватает обязательных файлов', 'err');
		} elseif (theme_activate($set)) {
			flash('Включён набор «' . ($m['name'] ?? $set) . '»');
		} else {
			flash('Не удалось включить набор', 'err');
		}
		redirect('templates.php');
	}

	if ($a === 'save') {
		$p = (string)($_POST['f'] ?? '');
		if (!theme_rel_valid($p)) {
			flash('Недопустимый файл', 'err');
			redirect('templates.php');
		}
		$content = (string)($_POST['content'] ?? '');
		$isJson = substr($p, -5) === '.json';

		// манифест: сохраняем только корректный JSON
		if ($isJson) {
			$j = json_decode($content, true);
			if (!is_array($j) || trim((string)($j['name'] ?? '')) === '') {
				flash('Манифест должен быть корректным JSON с полем "name" — сохранение отменено', 'err');
				redirect('templates.php?a=edit&f=' . rawurlencode($p));
			}
		}

		// бэкап предыдущей версии
		$bdir = ROOT . '/backups/templates/' . theme_name();
		if (!is_dir($bdir)) @mkdir($bdir, 0755, true);
		@copy(ROOT . '/' . $p, $bdir . '/' . basename($p) . '.' . date('Ymd-His') . '.bak');

		@file_put_contents(ROOT . '/' . $p, $content);

		// Проверка PHP-шаблонов: только синтаксис, без выполнения.
		// Шаблон рассчитан на контекст страницы ($CTX, $products, cart_count() и др.),
		// поэтому подключать его в админке нельзя — получим ложную ошибку
		// «Call to undefined function». token_get_all с TOKEN_PARSE ловит
		// настоящие синтаксические ошибки, ничего не исполняя.
		$err = null;
		if (substr($p, -4) === '.php') {
			try {
				token_get_all($content, TOKEN_PARSE);
			} catch (ParseError $e) {
				$err = $e->getMessage() . ' — строка ' . $e->getLine();
			} catch (Throwable $e) {
				$err = $e->getMessage();
			}
		}
		if ($err !== null) {
			$baks = glob($bdir . '/' . basename($p) . '.*.bak') ?: [];
			sort($baks);
			$last = end($baks);
			if ($last && @copy($last, ROOT . '/' . $p)) {
				flash('Синтаксическая ошибка PHP: ' . $err . '. Сохранение отменено, вернулась предыдущая версия', 'err');
			} else {
				flash('Синтаксическая ошибка PHP: ' . $err . '. Исправьте её вручную!', 'err');
			}
		} else {
			flash('Файл ' . $p . ' сохранён' . (substr($p, -4) === '.php' ? ' (синтаксис проверен)' : ''));
		}
		// если правили оформление — сразу обновляем CSS, который отдаётся сайту
		if (substr($p, -4) === '.css') theme_css_publish(true);
		cache_clear();
		redirect('templates.php?a=edit&f=' . rawurlencode($p));
	}
}

admin_layout_start('Наборы шаблонов', 'templates');

if ($a === 'edit'):
	$p = $editPath;
	$content = $editContent;
	$file = basename($p);
	$isCss = substr($p, -4) === '.css';
	$isJson = substr($p, -5) === '.json';
	$editManifest = theme_manifest(theme_name());
	$editSetName = $editManifest['name'] ?? theme_name();
?>
<div class="panel">
	<h2>Редактирование: <code><?= e($p) ?></code></h2>
	<p class="muted">
		<?php if ($isJson): ?>
			Манифест набора: название, описание, версия и автор. Это JSON — кавычки и запятые важны.
		<?php elseif ($isCss): ?>
			Оформление набора. Переменные темы (цвета, радиусы) собраны в блоке <code>:root</code> в начале файла.
		<?php else: ?>
			HTML с вставками PHP. Шпаргалка: <code>&lt;?= e($переменная) ?&gt;</code> — вывод с защитой от XSS;
			если в файле будет ошибка, CMS отменит сохранение и вернёт предыдущую версию.
			Переменные каждого шаблона описаны в комментарии в его начале.
		<?php endif; ?>
	</p>
	<form method="post" action="templates.php?a=save">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="f" value="<?= e($p) ?>">
		<textarea name="content" class="code-editor" spellcheck="false"><?= e($content) ?></textarea>
		<div class="ta-l mt-10">
			<button class="btn btn-pri" type="submit">Сохранить файл</button>
			<a class="btn" href="templates.php">К набору «<?= e($editSetName) ?>»</a>
			<?php if ($file === 'style.css'): ?><a class="btn" href="<?= e(theme_css_url()) ?>" target="_blank">Открыть CSS на сайте</a><?php endif; ?>
		</div>
	</form>
</div>

<?php else:
	$current = theme_name();
	$sets = theme_sets();
	$currentName = theme_manifest($current)['name'] ?? $current;
?>
<p class="muted">Набор шаблонов — это папка в <code>templates/</code> с разметкой страниц, файлом <code>style.css</code> и манифестом <code>manifest.json</code>. Активный набор определяет, как выглядит сайт; редактор ниже правит файлы именно активного набора.</p>

<div class="panel">
	<h2>Наборы шаблонов</h2>
	<div class="theme-grid">
		<?php foreach ($sets as $slug => $m):
			$isActive = ($slug === $current);
			$ok = theme_valid($slug);
			$missing = [];
			if (!$ok) {
				foreach (theme_required_files() as $rf) {
					if (!is_file(ROOT . '/templates/' . $slug . '/' . $rf)) $missing[] = $rf;
				}
			}
		?>
		<div class="theme-card<?= $isActive ? ' is-active' : '' ?>">
			<div class="theme-card-head">
				<strong><?= e($m['name']) ?></strong>
				<?php if ($isActive): ?><span class="pill pill-ok">Текущий</span><?php endif; ?>
			</div>
			<p class="theme-card-desc"><?= e($m['description']) ?></p>
			<div class="theme-card-meta muted">
				<code>templates/<?= e($slug) ?></code>
				<?php if ($m['version'] !== ''): ?> · v<?= e($m['version']) ?><?php endif; ?>
				<?php if ($m['author'] !== ''): ?> · <?= e($m['author']) ?><?php endif; ?>
			</div>
			<?php if ($missing): ?>
			<div class="flash flash-warn">Не хватает файлов: <?= e(implode(', ', $missing)) ?></div>
			<?php endif; ?>
			<div class="theme-card-foot">
				<?php if ($isActive): ?>
					<span class="muted">Набор используется на сайте</span>
				<?php else: ?>
					<form method="post" action="templates.php?a=activate" class="inline-form">
						<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
						<input type="hidden" name="set" value="<?= e($slug) ?>">
						<button class="btn btn-pri btn-sm" type="submit"<?= $ok ? '' : ' disabled' ?>>Сделать текущим</button>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php endforeach; ?>
	</div>
	<?php if (!$sets): ?>
	<p class="muted">Наборы не найдены: в папках <code>templates/*</code> нет <code>manifest.json</code>.</p>
	<?php endif; ?>
</div>

<div class="panel">
	<h2>Файлы набора «<?= e($currentName) ?>»</h2>
	<table class="files-table">
		<thead><tr><th>Файл</th><th>Размер</th><th>Изменён</th><th class="ta-r">Действия</th></tr></thead>
		<tbody>
		<?php foreach (theme_editable_files($current) as $f):
			$rel = theme_rel($current, $f['name']);
		?>
		<tr>
			<td><a href="templates.php?a=edit&f=<?= rawurlencode($rel) ?>"><code><?= e($f['name']) ?></code></a></td>
			<td class="muted"><?= number_format($f['size'] / 1024, 1) ?> КБ</td>
			<td class="muted"><?= $f['mtime'] ? date('d.m.Y H:i', $f['mtime']) : '—' ?></td>
			<td class="ta-r"><a class="btn btn-sm" href="templates.php?a=edit&f=<?= rawurlencode($rel) ?>">Изменить</a></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p class="muted mt-10">Копия файла перед каждым сохранением кладётся в <code>backups/templates/<?= e($current) ?>/</code>.</p>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
