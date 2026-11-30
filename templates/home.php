<?php /* home.php — главная страница. Переменные: $products (последние 8 товаров) */ ?>
<section class="hero">
        <h1><?= e(setting('home_title', 'Добро пожаловать!')) ?></h1>
        <?php if (setting('home_text')): ?><p class="hero-text"><?= nl2br(e(setting('home_text'))) ?></p><?php endif; ?>
        <a class="btn btn-pri" href="<?= e(url('/catalog')) ?>">Перейти в каталог</a>
</section>

<?php if ($products): ?>
<section class="home-products">
        <h2>Новинки каталога</h2>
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
</section>
<?php endif; ?>
