<?php /* home.php — главная страница. Переменные: $products (последние товары), $hero (картинка баннера) */ ?>
<section class="hero">
	<div class="hero-bg">
		<?php if (!empty($hero)): ?>
			<img src="<?= e(url($hero)) ?>" alt="">
		<?php else: ?>
			<img src="<?= e(url('/assets/demo/hero.jpg')) ?>" alt="">
		<?php endif; ?>
	</div>
	<div class="hero-in">
		<h1><?= e(setting('home_title', 'Каталог продукции')) ?></h1>
		<?php if (setting('home_text')): ?><p class="hero-text"><?= nl2br(e(setting('home_text'))) ?></p><?php endif; ?>
		<a class="btn btn-pri" href="<?= e(url('/catalog')) ?>">Перейти в каталог &rarr;</a>
	</div>
</section>

<?php if ($products): ?>
<section class="home-products">
	<div class="cat-head-row">
		<h2 style="margin:0;font-size:22px">Популярные товары</h2>
		<a class="muted" href="<?= e(url('/catalog')) ?>">Смотреть все &rarr;</a>
	</div>
	<div class="grid products-grid">
		<?php foreach ($products as $p): ?>
		<a class="card product-card" href="<?= e(url(product_url($p))) ?>">
			<div class="card-img"><?= img_tag(json_first($p['images']), true, $p['title']) ?></div>
			<div class="card-body">
				<div class="card-title"><?= e($p['title']) ?></div>
				<?php if (!empty($p['short_description'])): ?><div class="card-desc"><?= e(excerpt($p['short_description'], 70)) ?></div><?php endif; ?>
				<div class="price"><?= money($p['price']) ?></div>
				<div class="card-more">
					<span class="btn btn-sm">Подробнее &rarr;</span>
					<span class="btn btn-sm" aria-hidden="true">&#128722;</span>
				</div>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>
