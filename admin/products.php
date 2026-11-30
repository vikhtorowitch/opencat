<?php
// OpenCat — товары каталога
require __DIR__ . '/_inc.php';

$a = $_GET['a'] ?? 'list';
$id = (int)($_GET['id'] ?? 0);

/** Дерево разделов для select'а формы товара */
function prod_cat_options(array $t, array $ids, int $selected, int $level = 0): void {
        foreach ($ids as $cid) {
                $c = $t['byId'][$cid];
                echo '<option value="' . (int)$cid . '"' . ($selected === (int)$cid ? ' selected' : '') . '>' . str_repeat('&nbsp;&nbsp;', $level) . e($c['title']) . '</option>';
                if ($c['children']) prod_cat_options($t, $c['children'], $selected, $level + 1);
        }
}

if (is_post()) {
        check_csrf();

        if ($a === 'save') {
                $id = (int)($_POST['id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                if ($title === '') { flash('Введите название товара', 'err'); redirect('products.php'); }

                $slug = slugify(trim($_POST['slug'] ?? '') ?: $title);
                $slug = slug_unique('products', $slug, $id);
                $price = str_replace([' ', ','], ['', '.'], trim($_POST['price'] ?? '0'));

                // изображения: существующие минус удалённые + новые
                $imgs = [];
                if ($id) {
                        $old = q1("SELECT images FROM products WHERE id=?", [$id]);
                        $imgs = $old ? (json_decode((string)$old['images'], true) ?: []) : [];
                        $del = (array)($_POST['del_img'] ?? []);
                        foreach ($del as $f) {
                                $f = basename((string)$f);
                                $k = array_search($f, $imgs, true);
                                if ($k !== false) {
                                        unset($imgs[$k]);
                                        img_unlink($f);
                                }
                        }
                }
                if (!empty($_FILES['imgs']) && ($_FILES['imgs']['name'][0] ?? '') !== '') {
                        $imgs = array_merge($imgs, img_multi($_FILES['imgs']));
                }
                $imagesJson = json_encode(array_values($imgs), JSON_UNESCAPED_UNICODE);

                if ($id) {
                        q("UPDATE products SET category_id=?, title=?, slug=?, sku=?, price=?, short_description=?, description=?, images=?, seo_title=?, seo_description=?, is_active=?, sort=?, updated_at=? WHERE id=?",
                                [(int)($_POST['category_id'] ?? 0), $title, $slug, trim($_POST['sku'] ?? ''), $price, trim($_POST['short_description'] ?? ''),
                                 sanitize_html($_POST['description'] ?? ''), $imagesJson, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
                                 isset($_POST['is_active']) ? 1 : 0, (int)($_POST['sort'] ?? 0), now(), $id]);
                        flash('Товар сохранён');
                } else {
                        q("INSERT INTO products (category_id, title, slug, sku, price, short_description, description, images, seo_title, seo_description, is_active, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                                [(int)($_POST['category_id'] ?? 0), $title, $slug, trim($_POST['sku'] ?? ''), $price, trim($_POST['short_description'] ?? ''),
                                 sanitize_html($_POST['description'] ?? ''), $imagesJson, trim($_POST['seo_title'] ?? ''), trim($_POST['seo_description'] ?? ''),
                                 isset($_POST['is_active']) ? 1 : 0, (int)($_POST['sort'] ?? 0), now(), now()]);
                        $id = (int)last_id();
                        flash('Товар добавлен');
                }
                cache_clear();
                redirect('products.php?a=edit&id=' . $id);
        }

        if ($a === 'delete') {
                $id = (int)($_POST['id'] ?? 0);
                $old = q1("SELECT images FROM products WHERE id=?", [$id]);
                if ($old) {
                        foreach (json_decode((string)$old['images'], true) ?: [] as $f) img_unlink($f);
                        q("DELETE FROM products WHERE id=?", [$id]);
                        flash('Товар удалён');
                }
                cache_clear();
                redirect('products.php');
        }
}

admin_layout_start('Товары', 'products');

if ($a === 'edit'):
        $p = $id ? q1("SELECT * FROM products WHERE id=?", [$id]) : null;
        $imgs = $p ? (json_decode((string)$p['images'], true) ?: []) : [];
        $catId = $p ? (int)$p['category_id'] : (int)($_GET['cat'] ?? 0);
        $t = categories_tree(true);
?>
<div class="panel">
        <h2><?= $p ? 'Изменить товар' : 'Новый товар' ?></h2>
        <form method="post" enctype="multipart/form-data" action="products.php?a=save">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int)$id ?>">

                <label>Раздел
                        <select name="category_id">
                                <option value="0">— без раздела —</option>
                                <?php prod_cat_options($t, $t['root'], $catId); ?>
                        </select>
                </label>

                <label>Название * <input name="title" value="<?= e($p['title'] ?? '') ?>" required data-slug-from="slug"></label>
                <label>Адрес (ЧПУ, латиницей) <input name="slug" value="<?= e($p['slug'] ?? '') ?>" placeholder="заполнится автоматически"></label>
                <label>Артикул <input name="sku" value="<?= e($p['sku'] ?? '') ?>"></label>
                <label>Цена <input name="price" value="<?= e(($p['price'] ?? '0') !== '' ? rtrim(rtrim((string)$p['price'], '0'), '.') : '0') ?>"></label>

                <label>Краткое описание <textarea name="short_description" rows="3"><?= e($p['short_description'] ?? '') ?></textarea> <span class="muted">используется в карточке и в SEO-описании</span></label>
                <label>Полное описание</label>
                <textarea class="rte-src" name="description" rows="10"><?= e($p['description'] ?? '') ?></textarea>

                <fieldset>
                        <legend>Фотографии (можно выбрать несколько)</legend>
                        <?php if ($imgs): ?>
                        <div class="imgs-edit">
                                <?php foreach ($imgs as $f): ?>
                                <div class="img-edit">
                                        <span class="img-thumb"><?= img_tag($f, true, '') ?></span>
                                        <label class="check"><input type="checkbox" name="del_img[]" value="<?= e($f) ?>"> удалить</label>
                                </div>
                                <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <input type="file" name="imgs[]" multiple accept="image/*">
                </fieldset>

                <fieldset class="seo-box">
                        <legend>SEO (можно оставить пустым — заполнится автоматически)</legend>
                        <label>Title <input name="seo_title" value="<?= e($p['seo_title'] ?? '') ?>" placeholder="По умолчанию: «<?= e($p['title'] ?? '') ?> — <?= e(setting('site_name')) ?>»"></label>
                        <label>Description <textarea name="seo_description" rows="2"><?= e($p['seo_description'] ?? '') ?></textarea> <span class="muted">по умолчанию: краткое описание товара</span></label>
                </fieldset>

                <label>Порядок сортировки <input type="number" name="sort" value="<?= (int)($p['sort'] ?? 0) ?>"></label>
                <label class="check"><input type="checkbox" name="is_active" value="1" <?= (!isset($p['is_active']) || $p['is_active']) ? 'checked' : '' ?>> Показывать на сайте</label>

                <button class="btn btn-pri" type="submit">Сохранить</button>
                <a class="btn" href="products.php">Отмена</a>
        </form>
</div>

<?php else:
        // список с фильтром
        $fc = (int)($_GET['fc'] ?? 0);
        $fq = trim($_GET['fq'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per = 25;
        $where = [];
        $params = [];
        if ($fc) {
                $ids = cat_descendants($fc, true);
                $where[] = 'category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
                $params = array_merge($params, $ids);
        }
        if ($fq !== '') { $where[] = 'title LIKE ?'; $params[] = '%' . $fq . '%'; }
        $wSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int)qv("SELECT COUNT(*) FROM products" . $wSql, $params);
        $offset = ($page - 1) * $per;
        $rows = q("SELECT * FROM products" . $wSql . " ORDER BY id DESC LIMIT $per OFFSET $offset", $params);
?>
<form class="filter-bar" method="get">
        <select name="fc">
                <option value="0">— все разделы —</option>
                <?php prod_cat_options(categories_tree(true), categories_tree(true)['root'], $fc); ?>
        </select>
        <input type="search" name="fq" value="<?= e($fq) ?>" placeholder="Поиск по названию">
        <button class="btn" type="submit">Найти</button>
        <a class="btn btn-pri" href="products.php?a=edit">+ Добавить товар</a>
</form>
<p class="muted">Всего товаров: <?= $total ?></p>
<div class="panel">
        <table>
                <thead><tr><th>Товар</th><th>Раздел</th><th>Цена</th><th>Показ</th><th class="ta-r">Действия</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                        <td><a href="products.php?a=edit&id=<?= (int)$r['id'] ?>"><strong><?= e($r['title']) ?></strong></a></td>
                        <td class="muted"><?= e(cat_by((int)$r['category_id'], true)['title'] ?? '—') ?></td>
                        <td><?= money($r['price']) ?></td>
                        <td><?= $r['is_active'] ? '<span class="pill pill-ok">да</span>' : '<span class="pill">нет</span>' ?></td>
                        <td class="ta-r">
                                <a class="btn btn-sm" href="<?= e(root_base() . product_url($r, true)) ?>" target="_blank">На сайте</a>
                                <form method="post" class="inline" onsubmit="return confirm('Удалить товар «<?= e($r['title']) ?>»?');">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="a" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                        <button class="btn btn-sm btn-danger" type="submit">Удалить</button>
                                </form>
                        </td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?><tr><td colspan="5" class="muted">Товаров нет. Добавьте первый.</td></tr><?php endif; ?>
                </tbody>
        </table>
</div>
<?php
        $qs = array_filter(['fc' => $fc ?: '', 'fq' => $fq, 'page' => ''], fn($v) => $v !== '');
        echo admin_pager($total, $page, $per, 'products.php', $qs);
endif; ?>

<?php admin_layout_end(); ?>
