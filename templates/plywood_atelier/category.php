<?php /* category.php — раздел каталога. Переменные: $cat, $subs, $products, $total, $page, $per, $path, $bc, $filter_groups, $filter_values, $filter_action, $filter_reset, $filter_page_params */ ?>
<div class="wrap">
<?= $bc ?? '' ?>

<header class="page-head">
	<div class="page-head-in">
		<div>
			<p class="eyebrow"><?= $cat ? ($cat['parent_id'] ? 'Подраздел' : 'Раздел') : 'Каталог' ?></p>
			<h1><?= $cat ? e($cat['title']) : 'Все изделия' ?></h1>
		</div>
		<?php if (!empty($filter_active)): ?>
		<div class="page-head-count">Найдено: <?= (int)$total ?></div>
		<?php elseif ($cat && $total): $n = (int)$total; $w = ($n % 10 === 1 && $n % 100 !== 11) ? 'изделие' : ((($n % 10 >= 2 && $n % 10 <= 4) && ($n % 100 < 10 || $n % 100 >= 20)) ? 'изделия' : 'изделий'); ?>
		<div class="page-head-count"><?= $n ?> <?= $w ?></div>
		<?php endif; ?>
	</div>
	<?php if ($cat && $cat['description']): ?>
	<p class="page-head-desc"><?= e($cat['description']) ?></p>
	<?php endif; ?>
</header>

<?php if (!$cat): ?>
<div class="cat-intro">
	<div class="cat-intro-copy">
		<p class="eyebrow">Три направления</p>
		<h2>Упаковка, хранение и плетение</h2>
		<p>Подарочные наборы с лентой и гравировкой, интерьерные ящики для дома и плетёные корзины. Всё из берёзовой фанеры — с точной лазерной резкой и ручной сборкой.</p>
		<ul class="cat-intro-list">
			<li>Опт от 20 штук</li>
			<li>Логотип на крышке</li>
			<li>Нестандартные размеры</li>
		</ul>
	</div>
	<figure class="cat-intro-media">
		<img src="<?= e(url('/assets/art/studio.jpg')) ?>" alt="Ящики из фанеры в мастерской" loading="lazy">
	</figure>
</div>
<?php endif; ?>

<div class="cat-layout<?= !empty($filter_groups) ? ' has-side' : '' ?>">
	<?php if (!empty($filter_groups)): ?>
	<input type="checkbox" id="filters-toggle" class="side-toggle" hidden>
	<aside class="side">
		<label for="filters-toggle" class="side-head">
			<span>Фильтр</span>
			<span class="side-chev" aria-hidden="true"></span>
		</label>
		<div class="side-body">
			<?= params_filter_html($filter_groups, $filter_values ?? [], $filter_action ?? url($path), $filter_reset ?? url($path)) ?>
		</div>
	</aside>
	<?php endif; ?>

	<div class="cat-main">
		<?php if ($subs): ?>
		<div class="sub-grid">
			<?php foreach ($subs as $s): ?>
			<a class="sub-card" href="<?= e(url(cat_url($s))) ?>">
				<span class="sub-card-img"><?= img_tag($s['image'], true, $s['title']) ?></span>
				<span class="sub-card-body">
					<span class="sub-card-title"><?= e($s['title']) ?></span>
					<span class="sub-card-go" aria-hidden="true">&rarr;</span>
				</span>
			</a>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<?php if ($products): ?>
		<div class="prod-grid">
			<?php foreach ($products as $p): ?>
			<a class="pcard" href="<?= e(url(product_url($p))) ?>">
				<span class="pcard-img">
					<?= img_tag(json_first($p['images']), true, $p['title']) ?>
					<?php if (!empty($p['is_hit'])): ?><span class="tag">Хит</span><?php endif; ?>
					<?php if (!empty($p['is_new'])): ?><span class="tag tag-new">Новинка</span><?php endif; ?>
				</span>
				<span class="pcard-body">
					<span class="pcard-title"><?= e($p['title']) ?></span>
					<?php if (!empty($p['sku'])): ?><span class="pcard-sku">Арт. <?= e($p['sku']) ?></span><?php endif; ?>
					<?php if (!empty($p['short_description'])): ?><span class="pcard-desc"><?= e(excerpt($p['short_description'], 58)) ?></span><?php endif; ?>
					<span class="pcard-foot">
						<span class="pcard-price"><?= price_text($p['price']) ?: 'Цена по запросу' ?></span>
						<span class="pcard-arrow" aria-hidden="true">&rarr;</span>
					</span>
				</span>
			</a>
			<?php endforeach; ?>
		</div>
		<?= paginate($total, $page, $per, $path, $filter_page_params ?? []) ?>
		<?php elseif (!$subs && $cat): ?>
		<p class="empty"><?= !empty($filter_active) ? 'По выбранным параметрам ничего не нашлось. Попробуйте изменить фильтр.' : 'В этом разделе пока нет изделий.' ?></p>
		<?php endif; ?>
	</div>
</div>
</div>
