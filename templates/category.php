<?php /* category.php — страница раздела каталога. Переменные: $cat (или null), $subs, $products, $total, $page, $per, $path, $bc */ ?>
<?= $bc ?? '' ?>

<?php if ($cat): ?>
<h1><?= e($cat['title']) ?></h1>
<?php else: ?>
<h1>Каталог</h1>
<?php endif; ?>

<?php if ($cat && $cat['description']): ?>
<div class="cat-desc"><?= nl2br(e($cat['description'])) ?></div>
<?php endif; ?>

<?php if ($subs): ?>
<div class="grid subs-grid">
        <?php foreach ($subs as $s): ?>
        <a class="card sub-card" href="<?= e(url(cat_url($s))) ?>">
                <div class="card-img"><?= img_tag($s['image'], true, $s['title']) ?></div>
                <div class="card-body"><?= e($s['title']) ?></div>
        </a>
        <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($products): ?>
<div class="grid products-grid">
        <?php foreach ($products as $p): ?>
        <a class="card product-card" href="<?= e(url(product_url($p))) ?>">
                <div class="card-img"><?= img_tag(json_first($p['images']), true, $p['title']) ?></div>
                <div class="card-body">
                        <div class="card-title"><?= e($p['title']) ?></div>
                        <div class="price"><?= money($p['price']) ?></div>
                </div>
        </a>
        <?php endforeach; ?>
</div>
<?= paginate($total, $page, $per, $path) ?>
<?php elseif (!$subs && $cat): ?>
<p class="muted">В этом разделе пока нет товаров.</p>
<?php endif; ?>
