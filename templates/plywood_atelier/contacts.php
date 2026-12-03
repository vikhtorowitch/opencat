<?php /* contacts.php — контакты и форма. Переменные: $errors */ ?>
<div class="wrap">
<header class="page-head">
	<p class="eyebrow">Связаться</p>
	<h1>Контакты</h1>
	<p class="page-head-desc">Ответим на вопросы, посчитаем партию и пришлём образцы.</p>
</header>

<div class="contacts">
	<div class="contacts-info">
		<?php if (setting('phone')): ?>
		<div class="contact-row"><span class="contact-label">Телефон</span><a class="contact-value" href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a></div>
		<?php endif; ?>
		<?php if (setting('email')): ?>
		<div class="contact-row"><span class="contact-label">E-mail</span><a class="contact-value" href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a></div>
		<?php endif; ?>
		<?php if (setting('address')): ?>
		<div class="contact-row"><span class="contact-label">Адрес</span><span class="contact-value"><?= e(setting('address')) ?></span></div>
		<?php endif; ?>
		<?php if (setting('worktime')): ?>
		<div class="contact-row"><span class="contact-label">Часы работы</span><span class="contact-value"><?= e(setting('worktime')) ?></span></div>
		<?php endif; ?>
		<div class="contacts-note">Для оптовых заказов пришлите логотип и тираж — подготовим расчёт.</div>
	</div>

	<div class="contacts-form">
		<h2>Написать нам</h2>
		<?php if ($errors): ?>
		<div class="flash flash-err"><?= e(implode(' ', $errors)) ?></div>
		<?php endif; ?>
		<form method="post" class="form" action="<?= e(url('/contacts')) ?>">
			<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
			<input type="hidden" name="ts" value="<?= time() ?>">
			<label>Ваше имя<input type="text" name="name" required autocomplete="name"></label>
			<label>Телефон или e-mail<input type="text" name="contact" required></label>
			<label>Сообщение<textarea name="message" rows="5" required></textarea></label>
			<input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off" aria-hidden="true">
			<button type="submit" class="btn btn-solid">Отправить</button>
		</form>
	</div>
</div>
</div>
