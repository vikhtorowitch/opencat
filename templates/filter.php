<?php
/* filter.php — фильтр параметров раздела.
   Переменные: $groups (параметры), $values (текущие значения из ?pf), $action, $reset.
   Шаблон можно свободно править в админке: «Шаблоны» → templates/filter.php */
?>
<form class="param-filter" method="get" action="<?= e($action) ?>">
	<div class="pf-title">Фильтр</div>

	<?php foreach ($groups as $g):
		$k = $g['key'];
		$v = $values[$k] ?? null;
	?>
	<div class="pf-group">
		<div class="pf-name"><?= e($g['name']) ?><?php if ($g['unit'] !== ''): ?> <span class="pf-unit"><?= e($g['unit']) ?></span><?php endif; ?></div>

		<?php if ($g['type'] === 'number'): ?>
			<?php $min = is_array($v) ? (string)($v['min'] ?? '') : ''; $max = is_array($v) ? (string)($v['max'] ?? '') : ''; ?>
			<div class="pf-range">
				<input type="number" step="any" name="pf[<?= e($k) ?>][min]" value="<?= e($min) ?>" placeholder="от">
				<span class="pf-dash">—</span>
				<input type="number" step="any" name="pf[<?= e($k) ?>][max]" value="<?= e($max) ?>" placeholder="до">
			</div>

		<?php elseif ($g['type'] === 'bool'): ?>
			<select name="pf[<?= e($k) ?>]">
				<option value="">Все</option>
				<option value="1"<?= $v === '1' ? ' selected' : '' ?>>Да</option>
				<option value="0"<?= $v === '0' ? ' selected' : '' ?>>Нет</option>
			</select>

		<?php elseif ($g['type'] === 'list'): ?>
			<?php $sel = is_array($v) ? $v : []; ?>
			<div class="pf-list">
				<?php foreach ($g['options'] as $opt): ?>
				<label class="pf-check">
					<input type="checkbox" name="pf[<?= e($k) ?>][]" value="<?= e($opt) ?>"<?= in_array($opt, $sel, true) ? ' checked' : '' ?>>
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
		<a class="btn" href="<?= e($reset) ?>">Сбросить</a>
	</div>
</form>
