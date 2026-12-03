<?php /* home.php — главная. Переменные: $products (избранные), $roots (разделы), $hero */ ?>
<section class="hero">
	<div class="hero-media">
		<img src="<?= e(url('/assets/art/hero.jpg')) ?>" alt="Ящики из фанеры" fetchpriority="high">
	</div>
	<div class="wrap hero-in">
		<div class="hero-copy">
			<p class="eyebrow">Производство полного цикла</p>
			<h1><?= e(setting('home_title', 'Ящики из фанеры')) ?></h1>
			<?php if (setting('home_text')): ?>
			<p class="hero-lead"><?= e(setting('home_text')) ?></p>
			<?php else: ?>
			<p class="hero-lead">Подарочная и интерьерная упаковка, корзины и кашпо. Точная лазерная резка, ручная сборка, опт от 20 штук.</p>
			<?php endif; ?>
			<div class="hero-actions">
				<a class="btn btn-solid" href="<?= e(url('/catalog')) ?>">Смотреть каталог</a>
				<a class="btn btn-line" href="<?= e(url('/price')) ?>">Оптовый прайс</a>
			</div>
			<dl class="hero-stats">
				<div><dt>20+</dt><dd>моделей в каталоге</dd></div>
				<div><dt>5</dt><dd>размеров корзин</dd></div>
				<div><dt>от 20</dt><dd>штук в партии</dd></div>
			</dl>
		</div>
	</div>
</section>

<div class="strip">
	<div class="wrap strip-in">
		<span>Собственное производство</span>
		<span>Лазерная резка и гравировка</span>
		<span>Фанера ФК и ФСФ</span>
		<span>Доставка по России</span>
	</div>
</div>

<?php if (!empty($roots)): ?>
<section class="sect">
	<div class="wrap">
		<div class="sect-head">
			<div>
				<p class="eyebrow">Ассортимент</p>
				<h2>Разделы каталога</h2>
			</div>
			<a class="link-arrow" href="<?= e(url('/catalog')) ?>">Все изделия</a>
		</div>
		<div class="cat-grid">
			<?php foreach ($roots as $i => $r): ?>
			<a class="cat-card" href="<?= e(url(cat_url($r))) ?>">
				<span class="cat-card-img"><?= img_tag($r['image'], true, $r['title']) ?></span>
				<span class="cat-card-body">
					<span class="cat-card-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
					<span class="cat-card-title"><?= e($r['title']) ?></span>
					<span class="cat-card-go" aria-hidden="true">Смотреть</span>
				</span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
</section>
<?php endif; ?>

<?php if ($products): ?>
<section class="sect sect-tight">
	<div class="wrap">
		<div class="sect-head">
			<div>
				<p class="eyebrow">Избранное</p>
				<h2>Популярные изделия</h2>
			</div>
			<a class="link-arrow" href="<?= e(url('/catalog')) ?>">Весь каталог</a>
		</div>
		<div class="prod-grid">
			<?php foreach (array_slice($products, 0, 4) as $p): ?>
			<a class="pcard" href="<?= e(url(product_url($p))) ?>">
				<span class="pcard-img">
					<?= img_tag(json_first($p['images']), true, $p['title']) ?>
					<?php if (!empty($p['is_hit'])): ?><span class="tag">Хит</span><?php endif; ?>
					<?php if (!empty($p['is_new'])): ?><span class="tag tag-new">Новинка</span><?php endif; ?>
				</span>
				<span class="pcard-body">
					<span class="pcard-title"><?= e($p['title']) ?></span>
					<?php if (!empty($p['sku'])): ?><span class="pcard-sku">Арт. <?= e($p['sku']) ?></span><?php endif; ?>
					<span class="pcard-foot">
						<span class="pcard-price"><?= price_text($p['price']) ?: 'Цена по запросу' ?></span>
						<span class="pcard-arrow" aria-hidden="true">&rarr;</span>
					</span>
				</span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
</section>
<?php endif; ?>

<section class="sect split">
	<div class="wrap split-in">
		<figure class="split-media">
			<img src="<?= e(url('/assets/art/workshop.jpg')) ?>" alt="Сборка ящика в мастерской" loading="lazy">
			<figcaption>Сборка вручную, без посредников</figcaption>
		</figure>
		<div class="split-copy">
			<p class="eyebrow">О производстве</p>
			<h2>Своя мастерская, а не перепродажа</h2>
			<p>Мы режем, шлифуем и собираем каждое изделие сами. Поэтому держим размеры, кромку и сроки под контролем — от пробного образца до повторной партии.</p>
			<ol class="steps">
				<li><span class="steps-num">01</span><div><strong>Согласуем макет</strong><span>Размеры, породу, гравировку и упаковку.</span></div></li>
				<li><span class="steps-num">02</span><div><strong>Собираем образец</strong><span>Показываем фото и отправляем на согласование.</span></div></li>
				<li><span class="steps-num">03</span><div><strong>Повторяем в партии</strong><span>Держим геометрию и оттенок от штуки к штуке.</span></div></li>
			</ol>
			<a class="btn btn-line" href="<?= e(url('/contacts')) ?>">Обсудить заказ</a>
		</div>
	</div>
</section>

<section class="material">
	<div class="material-media"><img src="<?= e(url('/assets/art/material.jpg')) ?>" alt="Срез фанеры" loading="lazy"></div>
	<div class="wrap material-in">
		<div class="material-copy">
			<p class="eyebrow">Материал</p>
			<h2>Честная фанера. Аккуратная кромка. Ручная сборка.</h2>
			<p>Берёзовая фанера ФК и ФСФ, шлифовка до гладкости, безопасные масла и морилки. Никакого пластика под деревом.</p>
		</div>
	</div>
</section>

<section class="cta">
	<div class="cta-media"><img src="<?= e(url('/assets/art/cta.jpg')) ?>" alt="" loading="lazy"></div>
	<div class="wrap cta-in">
		<div class="cta-copy">
			<p class="eyebrow">Опт и корпоративные заказы</p>
			<h2>Соберём партию под ваш проект</h2>
			<p>Логотип на крышке, индивидуальные размеры, упаковка в крафт. Пришлём прайс и сроки в течение рабочего дня.</p>
			<div class="cta-actions">
				<a class="btn btn-light" href="<?= e(url('/price')) ?>">Получить прайс</a>
				<a class="btn btn-dark-line" href="<?= e(url('/contacts')) ?>">Написать нам</a>
			</div>
		</div>
	</div>
</section>
