<?php /* search.php — поиск по каталогу. Переменные: $q, $results */ ?>
<h1>Поиск</h1>
<form class="search-big" action="<?= e(url('/search')) ?>" method="get">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Что ищем?" aria-label="Поиск">
        <button type="submit" class="btn btn-pri">Найти</button>
</form>

<?php if ($q !== ''): ?>
        <?php if ($results): ?>
        <p class="muted">Найдено товаров: <?= count($results) ?></p>
        <div class="grid products-grid">
                <?php foreach ($results as $p): ?>
                <a class="card product-card" href="<?= e(url(product_url($p))) ?>">
                        <div class="card-img"><?= img_tag(json_first($p['images']), true, $p['title']) ?></div>
                        <div class="card-body">
                                <div class="card-title"><?= e($p['title']) ?></div>
                                <div class="price"><?= price_text($p['price']) ?></div>
                        </div>
                </a>
                <?php endforeach; ?>
        </div>
        <?php else: ?>
        <p>По запросу «<?= e($q) ?>» ничего не найдено. Попробуйте изменить запрос.</p>
        <?php endif; ?>
<?php endif; ?>
