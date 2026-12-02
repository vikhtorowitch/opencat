<?php /* product.php — карточка товара (светлая тема). Переменные: $p, $imgs, $bc, $related, $path, $param_rows, $params, $param_values, $variants */ ?>
<?= $bc ?>

<?php
// Галерея: картинки товара + картинки вариантов (вариант 0 — сама карточка)
$variants = $variants ?? [];
$gal = [];
foreach ($imgs as $f) $gal[] = ['file' => (string)$f, 'variant' => 0];
foreach ($variants as $v) {
	if ((string)$v['image'] !== '') $gal[] = ['file' => (string)$v['image'], 'variant' => (int)$v['id']];
}
$vTarget = [];
foreach ($gal as $i => $g) {
	if ($g['variant'] && !isset($vTarget[$g['variant']])) $vTarget[$g['variant']] = $i;
}
$firstVariant = $variants ? $variants[0] : null;
$startIdx = $firstVariant ? ($vTarget[(int)$firstVariant['id']] ?? 0) : 0;
?>

<article class="product-page">
	<div class="product-gallery">
		<div class="product-main-img">
			<?php if ($gal): ?>
				<?php foreach ($gal as $i => $g): ?>
				<div class="pimg<?= $i === $startIdx ? ' pimg-active' : '' ?>" id="pimg-<?= $i ?>"><?= img_tag($g['file'], false, $p['title']) ?></div>
				<?php endforeach; ?>
			<?php else: ?>
				<div class="pimg pimg-active" id="pimg-0"></div>
			<?php endif; ?>
		</div>
		<?php if (count($gal) > 1): ?>
		<div class="product-thumbs">
			<?php foreach ($gal as $i => $g): ?>
			<div class="pth<?= $i === $startIdx ? ' pth-active' : '' ?>" data-target="<?= $i ?>"><?= img_tag($g['file'], true, $p['title']) ?></div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>

	<div class="product-info">
		<h1><?= e($p['title']) ?></h1>
		<?php if (!empty($p['is_hit']) || !empty($p['is_new'])): ?>
		<div class="product-marks">
			<?php if (!empty($p['is_hit'])): ?><span class="badge badge-hit">Хит</span><?php endif; ?>
			<?php if (!empty($p['is_new'])): ?><span class="badge badge-new">Новинка</span><?php endif; ?>
		</div>
		<?php endif; ?>
		<?php if ($p['sku']): ?><div class="sku muted">Артикул: <?= e($p['sku']) ?></div><?php endif; ?>
		<div class="price product-price"><?= price_text($p['price']) ?></div>

		<?php if ($p['short_description']): ?>
		<div class="product-short"><?= nl2br(e($p['short_description'])) ?></div>
		<?php endif; ?>

		<?php if ($variants): ?>
		<div class="product-variants">
			<div class="pv-label">Вариант:</div>
			<div class="pv-list">
				<?php foreach ($variants as $v):
					$t = $vTarget[(int)$v['id']] ?? 0;
					$checked = ((int)$v['id'] === (int)$firstVariant['id']);
				?>
				<label class="pv-item<?= $checked ? ' pv-active' : '' ?>">
					<input type="radio" name="variant_pick" value="<?= (int)$v['id'] ?>" data-target="<?= (int)$t ?>"<?= $checked ? ' checked' : '' ?>>
					<?php if ((string)$v['image'] !== ''): ?><span class="pv-img"><?= img_tag($v['image'], true, $v['name']) ?></span><?php endif; ?>
					<span class="pv-name"><?= e($v['name']) ?></span>
				</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>

		<form method="post" action="<?= e(url('/cart/add')) ?>" class="add-form">
			<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
			<input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
			<input type="hidden" name="variant_id" value="<?= $firstVariant ? (int)$firstVariant['id'] : 0 ?>">
			<input type="hidden" name="back" value="<?= e($path) ?>">
			<label class="qty-label">Кол-во <input type="number" name="qty" value="1" min="1" class="inp-qty"></label>
			<button type="submit" class="btn btn-buy">В корзину</button>
		</form>
	</div>
</article>

<?php if (!empty($param_rows)): ?>
<section class="product-params">
	<h2>Характеристики</h2>
	<table class="param-table">
		<tbody>
		<?php foreach ($param_rows as $row): ?>
			<tr><th><?= e($row['name']) ?></th><td><?= e($row['value']) ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</section>
<?php endif; ?>

<?php if ($p['description']): ?>
<section class="product-desc">
	<h2>Описание</h2>
	<div class="rich"><?= $p['description'] /* очищается при сохранении в админке */ ?></div>
</section>
<?php endif; ?>

<?php if ($related): ?>
<section class="related">
	<h2>Похожие товары</h2>
	<div class="grid products-grid">
		<?php foreach ($related as $r): ?>
		<a class="card product-card" href="<?= e(url(product_url($r))) ?>">
			<div class="card-img"><?= img_tag(json_first($r['images']), true, $r['title']) ?></div>
			<div class="card-body">
				<div class="card-title"><?= e($r['title']) ?></div>
				<div class="price"><?= price_text($r['price']) ?></div>
			</div>
		</a>
		<?php endforeach; ?>
	</div>
</section>
<?php endif; ?>

<script>
(function () {
	var form = document.querySelector('.add-form');
	var hidden = form ? form.querySelector('input[name="variant_id"]') : null;

	function show(idx) {
		document.querySelectorAll('.pimg').forEach(function (el, i) {
			el.classList.toggle('pimg-active', i === idx);
		});
		document.querySelectorAll('.pth').forEach(function (el) {
			el.classList.toggle('pth-active', el.getAttribute('data-target') === String(idx));
		});
	}

	document.querySelectorAll('input[name="variant_pick"]').forEach(function (r) {
		if (r.checked && hidden) hidden.value = r.value;
		r.addEventListener('change', function () {
			if (hidden) hidden.value = r.value;
			show(parseInt(r.getAttribute('data-target'), 10) || 0);
			document.querySelectorAll('.pv-item').forEach(function (l) { l.classList.remove('pv-active'); });
			if (r.closest('.pv-item')) r.closest('.pv-item').classList.add('pv-active');
		});
	});

	document.querySelectorAll('.pth').forEach(function (t) {
		t.addEventListener('click', function () {
			show(parseInt(t.getAttribute('data-target'), 10) || 0);
		});
	});
})();
</script>
