<?php /* home.php — главная страница (светлая тема). Переменные: $products (популярные), $roots (разделы верхнего уровня), $hero */ ?>
<section class="hero">
	<h1><?= e(setting('home_title', 'Добро пожаловать!')) ?></h1>
	<?php if (setting('home_text')): ?><p class="hero-text"><?= nl2br(e(setting('home_text'))) ?></p><?php endif; ?>
	<a class="btn btn-pri" href="<?= e(url('/catalog')) ?>">Перейти в каталог</a>
</section>

<?php if (!empty($roots)): ?>
<section class="home-sections">
	<h2>Разделы каталога</h2>
	<div class="grid subs-grid">
		<?php foreach ($roots as $r): ?>
		<a class="card sub-card" href="<?= e(url(cat_url($r))) ?>">
			<div class="card-img"><?= img_tag($r['image'], true, $r['title']) ?></div>
			<div class="card-body"><?= e($r['title']) ?></div>
		</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<?php if ($products): ?>
<section class="home-products">
	<h2>Популярные товары</h2>
	<div class="grid products-grid">
		<?php foreach (array_slice($products, 0, 8) as $p): ?>
		<a class="card product-card" href="<?= e(url(product_url($p))) ?>">
			<div class="card-img">
				<?= img_tag(json_first($p['images']), true, $p['title']) ?>
				<?php if (!empty($p['is_hit'])): ?><span class="badge badge-hit">Хит</span><?php endif; ?>
				<?php if (!empty($p['is_new'])): ?><span class="badge badge-new">Новинка</span><?php endif; ?>
			</div>
			<div class="card-body">
				<div class="card-title"><?= e($p['title']) ?></div>
				<?php if (!empty($p['sku'])): ?><div class="card-sku">Арт. <?= e($p['sku']) ?></div><?php endif; ?>
				<?php if (!empty($p['short_description'])): ?><div class="card-desc"><?= e(excerpt($p['short_description'], 60)) ?></div><?php endif; ?>
				<div class="price"><?= price_text($p['price']) ?></div>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
	<p class="home-more"><a class="btn" href="<?= e(url('/catalog')) ?>">Весь каталог &rarr;</a></p>
</section>
<?php endif; ?>

<section class="home-cta">
	<div class="home-cta-text">
		<h2>Оптовым покупателям</h2>
		<p>Пришлём актуальный прайс, условия по объёму и сроки изготовления.</p>
	</div>
	<a class="btn btn-pri" href="<?= e(url('/price')) ?>">Получить оптовый прайс</a>
</section>
