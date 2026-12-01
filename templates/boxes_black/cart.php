<?php /* cart.php — корзина и оформление заказа. Переменные: $items, $total, $done (номер заказа при успехе) */ ?>
<h1>Корзина</h1>

<?php if ($done): ?>
<div class="order-done">
        <h2>Заказ №<?= (int)$done ?> принят!</h2>
        <p>Спасибо! Мы свяжемся с вами в ближайшее время.</p>
        <a class="btn btn-pri" href="<?= e(url('/')) ?>">Вернуться на главную</a>
</div>

<?php elseif (!$items): ?>
<p>Корзина пуста. <a href="<?= e(url('/catalog')) ?>">Перейти в каталог</a></p>

<?php else: ?>
<form method="post" action="<?= e(url('/cart/update')) ?>" class="cart-form">
        <input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
        <table class="cart-table">
                <thead>
                        <tr><th>Товар</th><th>Цена</th><th>Кол-во</th><th>Сумма</th><th></th></tr>
                </thead>
                <tbody>
                        <?php foreach ($items as $i): ?>
                        <tr>
                                <td>
                                        <a href="<?= e(url(product_url($i))) ?>"><?= e($i['title']) ?></a>
                                        <?php if (!empty($i['variant_name'])): ?><div class="cart-variant muted">Вариант: <?= e($i['variant_name']) ?></div><?php endif; ?>
                                </td>
                                <td><?= money($i['price']) ?></td>
                                <td><input type="number" name="qty[<?= e($i['key']) ?>]" value="<?= (int)$i['qty'] ?>" min="0" class="inp-qty"></td>
                                <td><?= money($i['sum']) ?></td>
                                <td><button type="submit" class="btn-del" formaction="<?= e(url('/cart/remove')) ?>" name="key" value="<?= e($i['key']) ?>">Удалить</button></td>
                        </tr>
                        <?php endforeach; ?>
                </tbody>
        </table>
        <button type="submit" class="btn btn-sec">Пересчитать</button>
</form>

<form method="post" action="<?= e(url('/cart/order')) ?>" class="order-form">
        <input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
        <h2>Оформление заказа</h2>
        <label>Имя * <input type="text" name="name" required></label>
        <label>Телефон <input type="tel" name="phone"></label>
        <label>E-mail <input type="email" name="email"></label>
        <label>Комментарий <textarea name="comment" rows="3"></textarea></label>
        <div class="cart-total">Итого: <strong><?= money($total) ?></strong></div>
        <button type="submit" class="btn btn-buy">Оформить заказ</button>
</form>
<?php endif; ?>
