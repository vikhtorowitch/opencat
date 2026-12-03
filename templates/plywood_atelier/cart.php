<?php /* cart.php — корзина и заказ. Переменные: $items, $total, $done */ ?>
<div class="wrap">
<header class="page-head">
	<p class="eyebrow">Заказ</p>
	<h1><?= $done ? 'Заказ принят' : 'Корзина' ?></h1>
</header>

<?php if ($done): ?>
<div class="panel panel-narrow">
	<h2>Заказ №<?= (int)$done ?> принят</h2>
	<p>Спасибо! Мы свяжемся с вами в ближайшее время, уточним детали и сроки.</p>
	<a class="btn btn-solid" href="<?= e(url('/')) ?>">На главную</a>
</div>

<?php elseif (!$items): ?>
<div class="panel panel-narrow">
	<p>Корзина пуста.</p>
	<a class="btn btn-line" href="<?= e(url('/catalog')) ?>">Перейти в каталог</a>
</div>

<?php else: ?>
<form method="post" action="<?= e(url('/cart/update')) ?>" class="cart-form">
	<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
	<div class="cart-scroll">
		<table class="cart-table">
			<thead>
				<tr><th>Товар</th><th>Цена</th><th>Кол-во</th><th>Сумма</th><th></th></tr>
			</thead>
			<tbody>
				<?php foreach ($items as $i): ?>
				<tr>
					<td data-label="Товар">
						<a class="cart-name" href="<?= e(url(product_url($i))) ?>"><?= e($i['title']) ?></a>
						<?php if (!empty($i['variant_name'])): ?><div class="cart-variant">Вариант: <?= e($i['variant_name']) ?></div><?php endif; ?>
					</td>
					<td data-label="Цена"><?= money($i['price']) ?></td>
					<td data-label="Кол-во"><input type="number" name="qty[<?= e($i['key']) ?>]" value="<?= (int)$i['qty'] ?>" min="0" class="inp-qty"></td>
					<td data-label="Сумма"><?= money($i['sum']) ?></td>
					<td><button type="submit" class="btn-del" formaction="<?= e(url('/cart/remove')) ?>" name="key" value="<?= e($i['key']) ?>">Удалить</button></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<button type="submit" class="btn btn-line btn-sm">Пересчитать</button>
</form>

<form method="post" action="<?= e(url('/cart/order')) ?>" class="order-form">
	<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
	<h2>Оформление</h2>
	<div class="form-grid">
		<label>Имя *<input type="text" name="name" required autocomplete="name"></label>
		<label>Телефон<input type="tel" name="phone" autocomplete="tel" placeholder="+7 (___) ___-__-__"></label>
		<label>E-mail<input type="email" name="email" autocomplete="email"></label>
		<label class="form-wide">Комментарий<textarea name="comment" rows="3"></textarea></label>
	</div>
	<div class="order-total">Итого: <strong><?= money($total) ?></strong></div>
	<button type="submit" class="btn btn-solid">Оформить заказ</button>
</form>
<?php endif; ?>
</div>
