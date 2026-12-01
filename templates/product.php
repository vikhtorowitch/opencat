<?php /* product.php — карточка товара. Переменные: $p, $imgs, $bc, $related, $path, $param_rows, $params, $param_values */ ?>
<?= $bc ?>
<article class="product-page">
        <div class="product-gallery">
                <div class="product-main-img"><?= img_tag($imgs[0] ?? '', false, $p['title']) ?></div>
                <?php if (count($imgs) > 1): ?>
                <div class="product-thumbs">
                        <?php foreach ($imgs as $f): ?>
                        <div class="pth"><?= img_tag($f, true, $p['title']) ?></div>
                        <?php endforeach; ?>
                </div>
                <?php endif; ?>
        </div>
        <div class="product-info">
                <h1><?= e($p['title']) ?></h1>
                <?php if ($p['sku']): ?><div class="sku muted">Артикул: <?= e($p['sku']) ?></div><?php endif; ?>
                <div class="price product-price"><?= money($p['price']) ?></div>
                <form method="post" action="<?= e(url('/cart/add')) ?>" class="add-form">
                        <input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                        <input type="hidden" name="back" value="<?= e($path) ?>">
                        <label class="qty-label">Кол-во <input type="number" name="qty" value="1" min="1" class="inp-qty"></label>
                        <button type="submit" class="btn btn-buy">В корзину</button>
                </form>
                <?php if ($p['short_description']): ?>
                <div class="product-short"><?= nl2br(e($p['short_description'])) ?></div>
                <?php endif; ?>
        </div>
</article>

<?php if (!empty($param_rows)): ?>
<section class="product-params">
        <h2>Характеристики</h2>
        <table class="param-table">
                <tbody>
                <?php foreach ($param_rows as $row): ?>
                        <tr><th><?= e($row['name']) ?></th><td><?= e($row['value']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
        </table>
</section>
<?php endif; ?>

<?php if ($p['description']): ?>
<section class="product-desc">
        <h2>Описание</h2>
        <div class="rich"><?= $p['description'] /* очищается при сохранении в админке */ ?></div>
</section>
<?php endif; ?>

<?php if ($related): ?>
<section class="related">
        <h2>Похожие товары</h2>
        <div class="grid products-grid">
                <?php foreach ($related as $r): ?>
                <a class="card product-card" href="<?= e(url(product_url($r))) ?>">
                        <div class="card-img"><?= img_tag(json_first($r['images']), true, $r['title']) ?></div>
                        <div class="card-body">
                                <div class="card-title"><?= e($r['title']) ?></div>
                                <div class="price"><?= money($r['price']) ?></div>
                        </div>
                </a>
                <?php endforeach; ?>
        </div>
</section>
<?php endif; ?>
