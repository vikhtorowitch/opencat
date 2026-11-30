<?php
// OpenCat — разделы каталога (дерево)
require __DIR__ . '/_inc.php';

$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

if (is_post()) {
        check_csrf();

        if ($a === 'save') {
                $id = (int)($_POST['id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                if ($title === '') { flash('Введите название раздела', 'err'); redirect('categories.php'); }

                $slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
                $slug = slug_unique('categories', $slug, $id);

                // защита от зацикливания: нельзя выбрать в родители себя или своего потомка
                $parent = (int)($_POST['parent_id'] ?? 0);
                if ($id && ($parent === $id || in_array($id, cat_descendants($parent, true)))) $parent = 0;

                $image = null;
                if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
                        if (!img_allowed($_FILES['image']['tmp_name'])) flash('Картинка не загрузилась: допустимы только изображения', 'err');
                        else $image = img_process($_FILES['image']['tmp_name']);
                }
                if (!empty($_POST['del_image']) && $id) {
                        $old = q1("SELECT image FROM categories WHERE id=?", [$id]);
                        if ($old && $old['image']) img_unlink($old['image']);
                }

                if ($id) {
                        $set = 'parent_id=?, title=?, slug=?, description=?, seo_title=?, seo_description=?, sort=?, is_active=?, updated_at=?';
                        $params = [$parent, $title, $slug, trim($_POST['description'] ?? ''), trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''), (int)($_POST['sort'] ?? 0), isset($_POST['is_active']) ? 1 : 0, now()];
                        if ($image) { $set .= ', image=?'; $params[] = $image; }
                        $params[] = $id;
                        q("UPDATE categories SET $set WHERE id=?", $params);
                        flash('Раздел сохранён');
                } else {
                        q("INSERT INTO categories (parent_id, title, slug, description, seo_title, seo_description, sort, is_active, image, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                                [$parent, $title, $slug, trim($_POST['description'] ?? ''), trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''), (int)($_POST['sort'] ?? 0), isset($_POST['is_active']) ? 1 : 0, $image, now(), now()]);
                        $id = (int)last_id();
                        flash('Раздел добавлен');
                }
                cache_clear();
                redirect('categories.php?a=edit&id=' . $id);
        }

        if ($a === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                $kids = (int)qv("SELECT COUNT(*) FROM categories WHERE parent_id=?", [$id]);
                $prods = (int)qv("SELECT COUNT(*) FROM products WHERE category_id=?", [$id]);
                if ($kids || $prods) {
                        flash('Нельзя удалить раздел: сначала удалите или перенесите вложенные разделы (' . $kids . ') и товары (' . $prods . ')', 'err');
                } else {
                        $old = q1("SELECT image FROM categories WHERE id=?", [$id]);
                        if ($old && $old['image']) img_unlink($old['image']);
                        q("DELETE FROM categories WHERE id=?", [$id]);
                        flash('Раздел удалён');
                }
                cache_clear();
                redirect('categories.php');
        }
}

// ---------- Список ----------
function cat_print_admin_tree(array $t, array $ids, int $level): void {
        foreach ($ids as $cid) {
                $c = $t['byId'][$cid];
                $indent = str_repeat('&nbsp;&nbsp;&nbsp;', $level) . ($level ? '└ ' : '');
                ?>
                <tr>
                        <td><?= $indent ?><a href="categories.php?a=edit&id=<?= (int)$c['id'] ?>"><strong><?= e($c['title']) ?></strong></a></td>
                        <td class="muted">/<?= e(trim(cat_url($c, true), '/')) ?></td>
                        <td><?= $c['is_active'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
                        <td class="ta-r">
                                <a class="btn btn-sm" href="categories.php?a=edit&parent=<?= (int)$c['id'] ?>">+ вложенный</a>
                                <a class="btn btn-sm" href="categories.php?a=edit&id=<?= (int)$c['id'] ?>">Изменить</a>
                                <form method="post" class="inline" onsubmit="return confirm('Удалить раздел «<?= e($c['title']) ?>»?');">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="a" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                        <button class="btn btn-sm btn-danger" type="submit">Удалить</button>
                                </form>
                        </td>
                </tr>
                <?php
                if ($c['children']) cat_print_admin_tree($t, $c['children'], $level + 1);
        }
}

$t = categories_tree(true);
admin_layout_start('Разделы каталога', 'categories');
?>
<p><a class="btn btn-pri" href="categories.php?a=edit">+ Добавить раздел</a></p>

<?php if ($a === 'edit'): ?>
<?php
        $parentPre = (int)($_GET['parent'] ?? 0);
        $c = $id ? q1("SELECT * FROM categories WHERE id=?", [$id]) : null;
        $parentId = $c ? (int)$c['parent_id'] : $parentPre;
?>
<div class="panel">
        <h2><?= $c ? 'Изменить раздел' : 'Новый раздел' ?></h2>
        <form method="post" enctype="multipart/form-data" action="categories.php?a=save">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int)$id ?>">

                <label>Родительский раздел
                        <select name="parent_id">
                                <option value="0">— корень сайта —</option>
                                <?php
                                function cat_options(array $t, array $ids, int $selected, int $selfId, array $forbidden, int $level = 0): void {
                                        foreach ($ids as $cid) {
                                                if ($cid === $selfId || in_array($cid, $forbidden)) continue;
                                                $c = $t['byId'][$cid];
                                                echo '<option value="' . (int)$cid . '"' . ($selected === (int)$cid ? ' selected' : '') . '>' . str_repeat('&nbsp;&nbsp;', $level) . e($c['title']) . '</option>';
                                                if ($c['children']) cat_options($t, $c['children'], $selected, $selfId, $forbidden, $level + 1);
                                        }
                                }
                                $forbidden = $id ? cat_descendants($id, true) : [];
                                cat_options($t, $t['root'], $parentId, $id, $forbidden);
                                ?>
                        </select>
                </label>

                <label>Название * <input name="title" value="<?= e($c['title'] ?? '') ?>" required data-slug-from="slug"></label>
                <label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($c['slug'] ?? '') ?>" placeholder="заполнится автоматически"> <span class="muted">например: elektronika</span></label>
                <label>Описание <textarea name="description" rows="4"><?= e($c['description'] ?? '') ?></textarea></label>
                <label>Картинка <?php if (!empty($c['image'])): ?><span class="img-thumb"><?= img_tag($c['image'], true, '') ?></span><label class="check"><input type="checkbox" name="del_image" value="1"> удалить картинку</label><?php endif; ?>
                        <input type="file" name="image" accept="image/*">
                </label>

                <fieldset class="seo-box">
                        <legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
                        <label>Title (заголовок в поиске) <input name="seo_title" value="<?= e($c['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($c['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
                        <label>Description (описание в поиске) <textarea name="seo_description" rows="2"><?= e($c['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: начало описания выше</span></label>
                </fieldset>

                <label>Порядок сортировки <input type="number" name="sort" value="<?= (int)($c['sort'] ?? 0) ?>"></label>
                <label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($c['is_active']) || $c['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>

                <button class="btn btn-pri" type="submit">Сохранить</button>
                <a class="btn" href="categories.php">Отмена</a>
        </form>
</div>

<?php else: ?>
<div class="panel">
        <table>
                <thead><tr><th>Раздел</th><th>Адрес</th><th>Показ</th><th class="ta-r">Действия</th></tr></thead>
                <tbody>
                <?php if ($t['root']): cat_print_admin_tree($t, $t['root'], 0); ?>
                <?php else: ?><tr><td colspan="4" class="muted">Разделов пока нет. Добавьте первый.</td></tr><?php endif; ?>
                </tbody>
        </table>
</div>
<?php endif; ?>

<?php admin_layout_end(); ?>
