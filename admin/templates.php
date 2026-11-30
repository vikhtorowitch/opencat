<?php
// OpenCat — редактор шаблонов (HTML/CSS)
require __DIR__ . '/_inc.php';

$a = $_GET['a'] ?? 'list';

/** Разрешённые для редактирования файлы: templates/*.php и assets/*.css */
function template_files(): array {
        $out = [];
        foreach (glob(ROOT . '/templates/*.php') ?: [] as $f) $out[] = ['path' => 'templates/' . basename($f), 'size' => filesize($f)];
        foreach (glob(ROOT . '/assets/*.css') ?: [] as $f) $out[] = ['path' => 'assets/' . basename($f), 'size' => filesize($f)];
        return $out;
}

function template_valid(string $p): bool {
        return (bool)preg_match('#^(templates/[A-Za-z0-9_\-]+\.php|assets/[A-Za-z0-9_\-]+\.css)$#', $p)
                && is_file(ROOT . '/' . $p);
}

if (is_post()) {
        check_csrf();
        if ($a === 'save') {
                $p = (string)($_POST['f'] ?? '');
                if (!template_valid($p)) { flash('Недопустимый файл', 'err'); redirect('templates.php'); }
                $content = $_POST['content'] ?? '';

                // бэкап предыдущей версии
                $bdir = ROOT . '/backups/templates';
                if (!is_dir($bdir)) @mkdir($bdir, 0755, true);
                @copy(ROOT . '/' . $p, $bdir . '/' . basename($p) . '.' . date('Ymd-His') . '.bak');

                @file_put_contents(ROOT . '/' . $p, $content);

                // проверка PHP-шаблонов на синтаксис: если шаблон сломан — откатываем
                $err = null;
                if (substr($p, -4) === '.php') {
                        ob_start();
                        try {
                                include ROOT . '/' . $p;
                        } catch (Throwable $ex) {
                                $err = $ex->getMessage();
                        }
                        ob_end_clean();
                }
                if ($err !== null) {
                        $bdir2 = ROOT . '/backups/templates';
                        $baks = glob($bdir2 . '/' . basename($p) . '.*.bak') ?: [];
                        sort($baks);
                        $last = end($baks);
                        if ($last && @copy($last, ROOT . '/' . $p)) {
                                flash('В шаблоне ошибка PHP (' . $err . ') — сохранение отменено, вернулась предыдущая версия', 'err');
                        } else {
                                flash('В шаблоне ошибка PHP: ' . $err . ' — исправьте её вручную!', 'err');
                        }
                } else {
                        flash('Файл ' . $p . ' сохранён' . (substr($p, -4) === '.php' ? ' (синтаксис проверен)' : ''));
                }
                cache_clear();
                redirect('templates.php?a=edit&f=' . rawurlencode($p));
        }
}

admin_layout_start('Шаблоны сайта', 'templates');

if ($a === 'edit'):
        $p = (string)($_GET['f'] ?? '');
        if (!template_valid($p)) { flash('Файл не найден', 'err'); redirect('templates.php'); }
        $content = file_get_contents(ROOT . '/' . $p);
?>
<div class="panel">
        <h2>Редактирование: <code><?= e($p) ?></code></h2>
        <p class="muted">Это HTML с вставками PHP. Небольшая шпаргалка: <code>&lt;?= e($переменная) ?&gt;</code> — вывести значение с защитой от XSS;
        <?php if (substr($p, -4) === '.php'): ?>если в файле будет ошибка синтаксиса, CMS отменит сохранение и вернёт предыдущую версию<?php endif; ?>.
        Переменные каждого шаблона описаны в комментарии в его начале.</p>
        <form method="post" action="templates.php?a=save">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="f" value="<?= e($p) ?>">
                <textarea name="content" class="code-editor" spellcheck="false"><?= e($content) ?></textarea>
                <div class="ta-l mt-10">
                        <button class="btn btn-pri" type="submit">Сохранить файл</button>
                        <a class="btn" href="templates.php">Назад</a>
                        <?php if (substr($p, 0, 7) === 'assets/'): ?><a class="btn" href="<?= e(root_base() . '/' . $p) ?>" target="_blank">Открыть на сайте</a><?php endif; ?>
                </div>
        </form>
</div>

<?php else: ?>
<p class="muted">Здесь можно править HTML-шаблоны и CSS темы. Все файлы сайта: <code>templates/*.php</code> — разметка страниц, <code>assets/style.css</code> — оформление. Изменения видны сразу (кэш чистится автоматически).</p>
<div class="panel">
        <table>
                <thead><tr><th>Файл</th><th>Размер</th><th class="ta-r">Действия</th></tr></thead>
                <tbody>
                <?php foreach (template_files() as $f): ?>
                <tr>
                        <td><a href="templates.php?a=edit&f=<?= rawurlencode($f['path']) ?>"><code><?= e($f['path']) ?></code></a></td>
                        <td class="muted"><?= number_format($f['size'] / 1024, 1) ?> КБ</td>
                        <td class="ta-r"><a class="btn btn-sm" href="templates.php?a=edit&f=<?= rawurlencode($f['path']) ?>">Изменить</a></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
        </table>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
