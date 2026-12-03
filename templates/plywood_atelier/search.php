<?php /* search.php — поиск. Переменные: $q, $results */ ?>
<div class="wrap">
<header class="page-head">
	<p class="eyebrow">Поиск</p>
	<h1>Что ищем?</h1>
</header>

<form class="search" action="<?= e(url('/search')) ?>" method="get">
	<input type="search" name="q" value="<?= e($q) ?>" placeholder="Ящик, корзина, кашпо…" aria-label="Поиск по каталогу">
	<button type="submit" class="btn btn-solid">Найти</button>
</form>

<?php if ($q !== ''): ?>
	<?php if ($results): ?>
	<p class="search-count">Найдено: <?= count($results) ?></p>
	<div class="prod-grid">
		<?php foreach ($results as $p): ?>
		<a class="pcard" href="<?= e(url(product_url($p))) ?>">
			<span class="pcard-img"><?= img_tag(json_first($p['images']), true, $p['title']) ?></span>
			<span class="pcard-body">
				<span class="pcard-title"><?= e($p['title']) ?></span>
				<span class="pcard-foot">
					<span class="pcard-price"><?= price_text($p['price']) ?: 'Цена по запросу' ?></span>
					<span class="pcard-arrow" aria-hidden="true">&rarr;</span>
				</span>
			</span>
		</a>
		<?php endforeach; ?>
	</div>
	<?php else: ?>
	<p class="empty">По запросу «<?= e($q) ?>» ничего не найдено. Попробуйте другое слово.</p>
	<?php endif; ?>
<?php endif; ?>
</div>
