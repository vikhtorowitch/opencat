<?php /* callback.php — обратный звонок / прайс. Переменные: $kind, $title, $marker, $errors, $sent, $is_price */ ?>
<?= $bc ?? '' ?>

<div class="wrap">
<div class="panel panel-narrow">
	<p class="eyebrow"><?= $is_price ? 'Оптовый прайс' : 'Обратная связь' ?></p>
	<h1><?= e($title) ?></h1>

	<?php if (!empty($sent)): ?>
		<div class="flash flash-ok">
			Заявка отправлена. Мы свяжемся с вами в ближайшее время.
			<?php if ($is_price): ?>Прайс пришлём на указанный контакт.<?php endif; ?>
		</div>
		<a class="btn btn-line" href="<?= e(url('/')) ?>">На главную</a>
	<?php else: ?>
		<p class="panel-lead">
			<?= $is_price
				? 'Оставьте контакты — пришлём актуальный прайс и условия для вашего объёма.'
				: 'Оставьте телефон — перезвоним в рабочее время и ответим на вопросы.' ?>
		</p>

		<?php if ($errors): ?>
		<div class="flash flash-err"><?= e(implode(' ', $errors)) ?></div>
		<?php endif; ?>

		<form method="post" action="<?= e(url('/' . $kind)) ?>" class="form">
			<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
			<label>Имя *<input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" required autocomplete="name"></label>
			<label>Телефон *<input type="tel" name="phone" value="<?= e($_POST['phone'] ?? '') ?>" required placeholder="+7 (___) ___-__-__" autocomplete="tel"></label>
			<label>E-mail <?php if ($is_price): ?><span class="label-note">необязательно</span><?php endif; ?>
				<input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" autocomplete="email">
			</label>
			<button type="submit" class="btn btn-solid btn-wide"><?= $is_price ? 'Получить прайс' : 'Жду звонка' ?></button>
			<p class="form-note">Нажимая кнопку, вы соглашаетесь на обработку персональных данных.</p>
		</form>
	<?php endif; ?>
</div>
</div>
