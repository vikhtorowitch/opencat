<?php
/* filter.php — фильтр параметров раздела (стиль как в референсе).
   Переменные: $groups, $values, $action, $reset.
   Шаблон можно свободно править в админке: «Шаблоны» → templates/filter.php */
?>
<form class="param-filter" method="get" action="<?= e($action) ?>">
	<div class="pf-title">Фильтр</div>

	<?php foreach ($groups as $g):
		$k = $g['key'];
		$v = $values[$k] ?? null;
	?>
	<div class="pf-group">
		<div class="pf-name"><?= e($g['name']) ?><?php if ($g['unit'] !== ''): ?> <span class="pf-unit">, <?= e($g['unit']) ?></span><?php endif; ?></div>

		<?php if ($g['type'] === 'number'): ?>
			<?php
			$min = is_array($v) ? (string)($v['min'] ?? '') : '';
			$max = is_array($v) ? (string)($v['max'] ?? '') : '';
			$lo = $g['min'] !== null ? $g['min'] : 0;
			$hi = $g['max'] !== null ? $g['max'] : 100;
			if ($hi <= $lo) $hi = $lo + 1;
			$curLo = $min !== '' ? max($lo, min($hi, (float)$min)) : $lo;
			$curHi = $max !== '' ? max($lo, min($hi, (float)$max)) : $hi;
			?>
			<div class="pf-slider" data-min="<?= e((string)$lo) ?>" data-max="<?= e((string)$hi) ?>">
				<div class="pf-range">
					<input type="number" step="1" min="0" name="pf[<?= e($k) ?>][min]" value="<?= e($min) ?>" placeholder="от <?= e((string)(int)$lo) ?>" data-role="min">
					<span class="pf-dash">—</span>
					<input type="number" step="1" min="0" name="pf[<?= e($k) ?>][max]" value="<?= e($max) ?>" placeholder="до <?= e((string)(int)$hi) ?>" data-role="max">
				</div>
				<div class="pf-track">
					<div class="pf-fill"></div>
					<input type="range" step="1" min="<?= e((string)(int)floor($lo)) ?>" max="<?= e((string)(int)ceil($hi)) ?>" value="<?= e((string)(int)round($curLo)) ?>" data-role="rmin" aria-label="<?= e($g['name']) ?>: от">
					<input type="range" step="1" min="<?= e((string)(int)floor($lo)) ?>" max="<?= e((string)(int)ceil($hi)) ?>" value="<?= e((string)(int)round($curHi)) ?>" data-role="rmax" aria-label="<?= e($g['name']) ?>: до">
				</div>
				<div class="pf-bounds"><span><?= e((string)(int)floor($lo)) ?></span><span><?= e((string)(int)ceil($hi)) ?></span></div>
			</div>

		<?php elseif ($g['type'] === 'bool'): ?>
			<div class="pf-bools">
				<label class="pf-radio"><input type="radio" name="pf[<?= e($k) ?>]" value=""<?= ($v === null || $v === '') ? ' checked' : '' ?>> Все</label>
				<label class="pf-radio"><input type="radio" name="pf[<?= e($k) ?>]" value="1"<?= $v === '1' ? ' checked' : '' ?>> Да</label>
				<label class="pf-radio"><input type="radio" name="pf[<?= e($k) ?>]" value="0"<?= $v === '0' ? ' checked' : '' ?>> Нет</label>
			</div>

		<?php elseif ($g['type'] === 'list'): ?>
			<?php $sel = is_array($v) ? $v : []; ?>
			<div class="pf-list">
				<?php foreach ($g['options'] as $opt): ?>
				<label class="pf-check">
					<input type="checkbox" name="pf[<?= e($k) ?>][]" value="<?= e($opt) ?>"<?= in_array($opt, $sel, true) ? ' checked' : '' ?>>
					<span class="pf-box" aria-hidden="true"></span>
					<span><?= e($opt) ?></span>
				</label>
				<?php endforeach; ?>
			</div>

		<?php else: ?>
			<input type="search" name="pf[<?= e($k) ?>]" value="<?= e(is_array($v) ? '' : (string)$v) ?>" placeholder="содержит…">
		<?php endif; ?>
	</div>
	<?php endforeach; ?>

	<div class="pf-actions">
		<button class="btn btn-pri" type="submit">Применить</button>
		<a class="btn" href="<?= e($reset) ?>">Сбросить фильтры</a>
	</div>
</form>

<script>
(function () {
	document.querySelectorAll('.pf-slider').forEach(function (box) {
		var lo = parseFloat(box.getAttribute('data-min'));
		var hi = parseFloat(box.getAttribute('data-max'));
		var rmin = box.querySelector('[data-role=rmin]');
		var rmax = box.querySelector('[data-role=rmax]');
		var imin = box.querySelector('[data-role=min]');
		var imax = box.querySelector('[data-role=max]');
		var fill = box.querySelector('.pf-fill');
		if (!rmin || !rmax) return;

		function paint() {
			var a = (parseFloat(rmin.value) - lo) / (hi - lo);
			var b = (parseFloat(rmax.value) - lo) / (hi - lo);
			fill.style.left = (a * 100) + '%';
			fill.style.right = ((1 - b) * 100) + '%';
		}
		function sync(from) {
			// только целые значения
			rmin.value = Math.round(parseFloat(rmin.value) || lo);
			rmax.value = Math.round(parseFloat(rmax.value) || hi);
			if (parseFloat(rmin.value) > parseFloat(rmax.value)) {
				if (from === 'rmin') rmin.value = rmax.value;
				else rmax.value = rmin.value;
			}
			imin.value = rmin.value;
			imax.value = rmax.value;
			paint();
		}
		rmin.addEventListener('input', function () { sync('rmin'); });
		rmax.addEventListener('input', function () { sync('rmax'); });
		imin.addEventListener('input', function () {
			if (imin.value !== '') rmin.value = Math.round(parseFloat(imin.value));
			paint();
		});
		imax.addEventListener('input', function () {
			if (imax.value !== '') rmax.value = Math.round(parseFloat(imax.value));
			paint();
		});
		paint();
	});
})();
</script>
