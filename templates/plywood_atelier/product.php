<?php /* product.php — карточка изделия. Переменные: $p, $imgs, $bc, $related, $path, $param_rows, $params, $param_values, $variants */ ?>
<div class="wrap">
<?= $bc ?>

<?php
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

<article class="product">
	<div class="product-gallery">
		<div class="product-main">
			<?php if ($gal): ?>
				<?php foreach ($gal as $i => $g): ?>
				<div class="pimg<?= $i === $startIdx ? ' is-active' : '' ?>" id="pimg-<?= $i ?>"><?= img_tag($g['file'], false, $p['title']) ?></div>
				<?php endforeach; ?>
			<?php else: ?>
				<div class="pimg is-active"><span class="pimg-empty">Нет фото</span></div>
			<?php endif; ?>
		</div>
		<?php if (count($gal) > 1): ?>
		<div class="product-thumbs">
			<?php foreach ($gal as $i => $g): ?>
			<button type="button" class="pth<?= $i === $startIdx ? ' is-active' : '' ?>" data-target="<?= $i ?>" aria-label="Фото <?= $i + 1 ?>"><?= img_tag($g['file'], true, $p['title']) ?></button>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
	</div>

	<div class="product-info">
		<p class="eyebrow"><?= e(cat_by((int)$p['category_id'])['title'] ?? 'Каталог') ?></p>
		<h1><?= e($p['title']) ?></h1>

		<div class="product-meta">
			<?php if ($p['sku']): ?><span>Артикул <?= e($p['sku']) ?></span><?php endif; ?>
			<?php if (!empty($p['is_hit'])): ?><span class="tag tag-inline">Хит</span><?php endif; ?>
			<?php if (!empty($p['is_new'])): ?><span class="tag tag-inline tag-new">Новинка</span><?php endif; ?>
		</div>

		<div class="product-price"><?= price_text($p['price']) ?: 'Цена по запросу' ?></div>

		<?php if ($p['short_description']): ?>
		<p class="product-short"><?= nl2br(e($p['short_description'])) ?></p>
		<?php endif; ?>

		<?php if ($variants): ?>
		<div class="variants">
			<div class="variants-label">Вариант</div>
			<div class="variants-list">
				<?php foreach ($variants as $v):
					$t = $vTarget[(int)$v['id']] ?? 0;
					$checked = ((int)$v['id'] === (int)$firstVariant['id']);
				?>
				<label class="variant<?= $checked ? ' is-active' : '' ?>">
					<input type="radio" name="variant_pick" value="<?= (int)$v['id'] ?>" data-target="<?= (int)$t ?>"<?= $checked ? ' checked' : '' ?>>
					<span class="variant-name"><?= e($v['name']) ?></span>
				</label>
				<?php endforeach; ?>
			</div>
		</div>
		<?php endif; ?>

		<form method="post" action="<?= e(url('/cart/add')) ?>" class="buy">
			<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
			<input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
			<input type="hidden" name="variant_id" value="<?= $firstVariant ? (int)$firstVariant['id'] : 0 ?>">
			<input type="hidden" name="back" value="<?= e($path) ?>">
			<label class="buy-qty">Кол-во
				<input type="number" name="qty" value="1" min="1" class="inp-qty">
			</label>
			<button type="submit" class="btn btn-solid">В корзину</button>
		</form>

		<?php
		// «Партия» и «Срок»: берём из параметров товара (по коду или названию),
		// иначе показываем значения по умолчанию.
		$findFact = function (array $codes, array $needles) use ($p, $param_values) {
			$values = $param_values ?? [];
			// ищем в своём разделе, затем в родительских — параметры часто заданы выше
			foreach (array_reverse(cat_chain((int)$p['category_id'])) as $c) {
				foreach (params_by_category((int)$c['id']) as $pp) {
					$code = strtolower(trim((string)($pp['code'] ?? '')));
					$nameL = mb_strtolower((string)($pp['name'] ?? ''), 'UTF-8');
					$byName = false;
					foreach ($needles as $needle) {
						if ($needle !== '' && mb_strpos($nameL, $needle, 0, 'UTF-8') !== false) { $byName = true; break; }
					}
					if (!in_array($code, $codes, true) && !$byName) continue;
					$raw = trim((string)($values[(int)$pp['id']] ?? ''));
					if ($raw === '') continue;
					return ['param' => $pp, 'value' => $raw];
				}
			}
			return null;
		};
		$pluralRu = function (int $n, string $one, string $few, string $many): string {
			$n = abs($n);
			if ($n % 100 >= 11 && $n % 100 <= 14) return $many;
			$d = $n % 10;
			if ($d === 1) return $one;
			if ($d >= 2 && $d <= 4) return $few;
			return $many;
		};
		$factText = function (?array $hit, string $default, string $one, string $few, string $many) use ($pluralRu): string {
			if (!$hit) return $default;
			$v = $hit['value'];
			$unit = trim((string)($hit['param']['unit'] ?? ''));
			if ($unit !== '') return $v . ' ' . $unit;
			return ctype_digit($v) ? $v . ' ' . $pluralRu((int)$v, $one, $few, $many) : $v;
		};

		$batch = $findFact(
			['partiya', 'party', 'min_partiya', 'min_qty', 'minimalnaya_partiya', 'tirazh'],
			['партия', 'тираж', 'минимальн']
		);
		$term = $findFact(
			['srok', 'srok_izgotovleniya', 'term', 'lead_time', 'delivery_time', 'delivery'],
			['срок', 'изготовлен']
		);
		$batchText = $factText($batch, '20 штук', 'штука', 'штуки', 'штук');
		$termText = $factText($term, '3 дня', 'день', 'дня', 'дней');
		// если эти параметры уже выводятся в общем списке — не дублируем
		$specialIds = array_filter([
			$batch ? (int)$batch['param']['id'] : 0,
			$term ? (int)$term['param']['id'] : 0,
		]);
		?>
		<dl class="product-facts">
			<?php foreach ($param_rows as $row): ?>
			<?php if (in_array((int)$row['id'], $specialIds, true)) continue; ?>
			<div><dt><?= e($row['name']) ?></dt><dd><?= e($row['value']) ?></dd></div>
			<?php endforeach; ?>
			<div><dt>Партия</dt><dd><?= e($batchText) ?></dd></div>
			<div><dt>Срок</dt><dd><?= e($termText) ?></dd></div>
		</dl>
	</div>
</article>
</div>

<?php if ($p['description']): ?>
<section class="sect sect-tight">
	<div class="wrap">
		<div class="prose">
			<h2>Описание</h2>
			<?= $p['description'] /* очищается при сохранении в админке */ ?>
		</div>
	</div>
</section>
<?php endif; ?>

<?php if ($related): ?>
<section class="sect sect-tight">
	<div class="wrap">
		<div class="sect-head">
			<div><p class="eyebrow">Ещё из раздела</p><h2>Похожие изделия</h2></div>
			<a class="link-arrow" href="<?= e(url('/catalog')) ?>">Весь каталог</a>
		</div>
		<div class="prod-grid compact">
			<?php foreach ($related as $r): ?>
			<a class="pcard" href="<?= e(url(product_url($r))) ?>">
				<span class="pcard-img"><?= img_tag(json_first($r['images']), true, $r['title']) ?></span>
				<span class="pcard-body">
					<span class="pcard-title"><?= e($r['title']) ?></span>
					<span class="pcard-foot">
						<span class="pcard-price"><?= price_text($r['price']) ?: 'Цена по запросу' ?></span>
						<span class="pcard-arrow" aria-hidden="true">&rarr;</span>
					</span>
				</span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
</section>
<?php endif; ?>

<script>
(function () {
	var form = document.querySelector('.buy');
	var hidden = form ? form.querySelector('input[name="variant_id"]') : null;

	function show(idx) {
		document.querySelectorAll('.pimg').forEach(function (el, i) {
			el.classList.toggle('is-active', i === idx);
		});
		document.querySelectorAll('.pth').forEach(function (el) {
			el.classList.toggle('is-active', el.getAttribute('data-target') === String(idx));
		});
	}

	document.querySelectorAll('input[name="variant_pick"]').forEach(function (r) {
		if (r.checked && hidden) hidden.value = r.value;
		r.addEventListener('change', function () {
			if (hidden) hidden.value = r.value;
			show(parseInt(r.getAttribute('data-target'), 10) || 0);
			document.querySelectorAll('.variant').forEach(function (l) { l.classList.remove('is-active'); });
			if (r.closest('.variant')) r.closest('.variant').classList.add('is-active');
		});
	});

	document.querySelectorAll('.pth').forEach(function (t) {
		t.addEventListener('click', function () {
			show(parseInt(t.getAttribute('data-target'), 10) || 0);
		});
	});
})();
</script>
