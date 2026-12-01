<?php /* home.php — главная. Переменные: $products (популярные), $roots (разделы верхнего уровня), $hero */ ?>
<section class="hero">
	<div class="hero-bg">
		<img src="<?= e(url(!empty($hero) ? $hero : '/assets/demo/hero.jpg')) ?>" alt="">
	</div>
	<div class="hero-in">
		<h1><?= e(setting('home_title', 'Каталог продукции')) ?></h1>
		<?php if (setting('home_text')): ?><p class="hero-text"><?= nl2br(e(setting('home_text'))) ?></p><?php endif; ?>
		<a class="btn btn-pri btn-glow" href="<?= e(url('/catalog')) ?>">Перейти в каталог &rarr;</a>
		<div class="hero-badges">
			<span><i class="hb-ico">&#127974;</i> Собственное производство</span>
			<span><i class="hb-ico">&#9989;</i> Высокое качество</span>
			<span><i class="hb-ico">&#128666;</i> Быстрая доставка</span>
		</div>
	</div>
</section>

<?php if (!empty($roots)): ?>
<section class="cat-cards">
	<?php foreach ($roots as $r): ?>
	<a class="cat-card" href="<?= e(url(cat_url($r))) ?>">
		<div class="cat-card-img"><?= img_tag($r['image'], true, $r['title']) ?></div>
		<div class="cat-card-body">
			<div class="cat-card-title"><?= e($r['title']) ?></div>
			<div class="cat-card-sub">от 20 шт.</div>
		</div>
		<span class="cat-card-go">&rarr;</span>
	</a>
	<?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($products): ?>
<section class="home-products">
	<div class="section-head">
		<h2>Популярные товары</h2>
		<a class="section-link" href="<?= e(url('/catalog')) ?>">Весь каталог &rarr;</a>
	</div>
	<div class="grid products-grid">
		<?php foreach ($products as $p): ?>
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
				<div class="price"><?= money($p['price']) ?></div>
				<span class="btn btn-sm btn-ghost">Подробнее &rarr;</span>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<section class="partner">
	<div class="partner-text">
		<h2>Ваш надёжный<br>партнёр в производстве<br>и декоре</h2>
		<ul class="partner-list">
			<li>Оптовые поставки</li>
			<li>Индивидуальные размеры</li>
			<li>Персонализация и логотип</li>
		</ul>
		<a class="btn btn-pri btn-glow" href="<?= e(url('/price')) ?>">Получить оптовый прайс &rarr;</a>
	</div>
	<div class="partner-img">
		<img src="<?= e(url('/assets/demo/box-002.jpg')) ?>" alt="">
	</div>
</section>

<section class="benefits">
	<div class="benefit"><i>&#128142;</i><span>Премиум-качество<br>материалов</span></div>
	<div class="benefit"><i>&#9881;</i><span>Индивидуальные<br>решения</span></div>
	<div class="benefit"><i>&#129309;</i><span>Выгодные условия<br>для оптовиков</span></div>
	<div class="benefit"><i>&#127911;</i><span>Персональный<br>менеджер</span></div>
</section>
