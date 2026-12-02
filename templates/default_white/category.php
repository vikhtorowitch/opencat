<?php /* category.php — страница раздела каталога (светлая тема). Переменные: $cat (или null), $subs, $products, $total, $page, $per, $path, $bc, $filter_groups, $filter_values, $filter_action, $filter_reset, $filter_page_params */ ?>
<?= $bc ?? '' ?>

<div class="cat-head-row">
	<h1><?= $cat ? e($cat['title']) : 'Каталог продукции' ?></h1>
	<?php if (!empty($filter_active)): ?><div class="cat-count muted">Найдено: <?= (int)$total ?></div><?php endif; ?>
</div>

<?php if ($cat && $cat['description']): ?>
<div class="cat-desc"><?= nl2br(e($cat['description'])) ?></div>
<?php endif; ?>

<?php if (!empty($filter_groups) || $subs): ?>
<div class="cat-layout">
	<aside class="cat-side">
		<?php if (!empty($filter_groups)): ?>
			<?= params_filter_html($filter_groups, $filter_values ?? [], $filter_action ?? url($path), $filter_reset ?? url($path)) ?>
		<?php endif; ?>

		<?php if ($subs): ?>
		<div class="param-filter sub-filter">
			<div class="pf-title">Подразделы</div>
			<?php foreach ($subs as $s): ?>
			<a class="sub-link" href="<?= e(url(cat_url($s))) ?>"><?= e($s['title']) ?></a>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</aside>

	<div class="cat-main">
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
		<?= paginate($total, $page, $per, $path, $filter_page_params ?? []) ?>
		<?php elseif (!$subs && $cat): ?>
		<p class="muted"><?= !empty($filter_active) ? 'По выбранным параметрам товаров нет. Попробуйте изменить фильтр.' : 'В этом разделе пока нет товаров.' ?></p>
		<?php endif; ?>

<?php if (!empty($filter_groups) || $subs): ?>
	</div>
</div>
<?php endif; ?>
