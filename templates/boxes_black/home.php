<?php /* home.php — главная. Переменные: $products (популярные), $roots (разделы верхнего уровня), $hero */ ?>
<section class="hero">
	<div class="hero-bg">
		<img src="<?= e(url(!empty($hero) ? $hero : '/assets/demo/hero.jpg')) ?>" alt="">
	</div>
	<div class="hero-in">
		<h1><?php
			$ht = setting('home_title', 'Ящики из фанеры оптом');
			$parts = preg_split('/\s+/u', trim($ht));
			if (count($parts) >= 3) {
				echo '<span>' . e($parts[0]) . '</span><span>' . e($parts[1]) . ' ' . e($parts[2]) . '</span>';
				$rest = array_slice($parts, 3);
				if ($rest) echo '<span>' . e(implode(' ', $rest)) . '</span>';
			} else {
				echo '<span>' . e($ht) . '</span>';
			}
		?></h1>
		<?php if (setting('home_text')): ?><p class="hero-text"><?= e(setting('home_text')) ?></p><?php endif; ?>
		<a class="btn btn-pri btn-glow" href="<?= e(url('/catalog')) ?>">Перейти в каталог &rarr;</a>
		<div class="hero-badges">
			<span><img src="<?= e(url('/assets/icons/factory.png')) ?>" alt=""> Собственное производство</span>
			<span><img src="<?= e(url('/assets/icons/quality.png')) ?>" alt=""> Высокое качество</span>
			<span><img src="<?= e(url('/assets/icons/delivery.png')) ?>" alt=""> Быстрая доставка</span>
		</div>
	</div>
	<?php if (setting('hero_neon', '1') === '1'): ?>
	<img class="hero-neon" src="<?= e(url('/assets/demo/neon.png')) ?>" alt="Дерево в деталях">
	<?php endif; ?>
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
	<div class="popular-row">
		<?php foreach (array_slice($products, 0, 4) as $p): ?>
		<a class="card product-card" href="<?= e(url(product_url($p))) ?>">
			<div class="card-img">
				<?= img_tag(json_first($p['images']), true, $p['title']) ?>
				<?php if (!empty($p['is_hit'])): ?><span class="badge badge-hit">Хит</span><?php endif; ?>
				<?php if (!empty($p['is_new'])): ?><span class="badge badge-new">Новинка</span><?php endif; ?>
			</div>
			<div class="card-body">
				<div class="card-title"><?= e($p['title']) ?></div>
				<?php if (!empty($p['sku'])): ?><div class="card-sku">Арт. <?= e($p['sku']) ?></div><?php endif; ?>
				<?php if (!empty($p['short_description'])): ?><div class="card-desc"><?= e(excerpt($p['short_description'], 40)) ?></div><?php endif; ?>
				<div class="price"><?= price_text($p['price']) ?></div>
				<span class="btn btn-sm btn-ghost">Подробнее &rarr;</span>
			</div>
		</a>
		<?php endforeach; ?>

		<aside class="partner">
			<div class="partner-img"><img src="<?= e(url('/assets/demo/box-002.jpg')) ?>" alt=""></div>
			<div class="partner-in">
				<div class="partner-text">
					<h2>Ваш надёжный партнёр в производстве и декоре</h2>
					<ul class="partner-list">
						<li>Оптовые поставки</li>
						<li>Индивидуальные размеры</li>
						<li>Персонализация и логотип</li>
					</ul>
					<a class="btn btn-pri btn-glow" href="<?= e(url('/price')) ?>">Получить оптовый прайс &rarr;</a>
				</div>
			</div>
		</aside>
	</div>
</section>
<?php endif; ?>

<section class="benefits">
	<div class="benefit"><img src="<?= e(url('/assets/icons/premium.png')) ?>" alt=""><span>Премиум-качество материалов</span></div>
	<div class="benefit"><img src="<?= e(url('/assets/icons/custom.png')) ?>" alt=""><span>Индивидуальные решения</span></div>
	<div class="benefit"><img src="<?= e(url('/assets/icons/wholesale.png')) ?>" alt=""><span>Выгодные условия для оптовиков</span></div>
	<div class="benefit"><img src="<?= e(url('/assets/icons/manager.png')) ?>" alt=""><span>Персональный менеджер</span></div>
	<div class="subscribe">
		<span class="sub-ico"><img src="<?= e(url('/assets/icons/manager.png')) ?>" alt=""></span>
		<div class="sub-body">
			<div class="sub-title">Будьте в курсе новинок и специальных предложений</div>
			<form method="post" action="<?= e(url('/price')) ?>">
				<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
				<input type="hidden" name="name" value="Подписка">
				<input type="email" name="email" placeholder="Ваш e-mail" required>
				<button class="btn btn-pri" type="submit">Подписаться</button>
			</form>
		</div>
	</div>
</section>
