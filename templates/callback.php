<?php /* callback.php — форма обратной связи (звонок / оптовый прайс).
   Переменные: $kind, $title, $marker, $errors, $sent, $is_price */ ?>
<?= $bc ?? '' ?>

<div class="cb-wrap">
	<div class="cb-card">
		<h1><?= e($title) ?></h1>

		<?php if (!empty($sent)): ?>
			<div class="flash flash-ok">
				Заявка отправлена! Мы свяжемся с вами в ближайшее время.
				<?php if ($is_price): ?>Прайс пришлём на указанный контакт.<?php endif; ?>
			</div>
			<a class="btn btn-pri" href="<?= e(url('/')) ?>">На главную</a>
		<?php else: ?>
			<p class="muted">
				<?= $is_price
					? 'Оставьте контакты — пришлём актуальный оптовый прайс и условия для вашего объёма.'
					: 'Оставьте телефон — перезвоним в рабочее время и ответим на вопросы.' ?>
			</p>

			<?php if ($errors): ?>
			<div class="flash flash-err"><?= e(implode(' ', $errors)) ?></div>
			<?php endif; ?>

			<form method="post" action="<?= e(url('/' . $kind)) ?>" class="cb-form">
				<input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
				<label>Имя * <input type="text" name="name" value="<?= e($_POST['name'] ?? '') ?>" required></label>
				<label>Телефон * <input type="tel" name="phone" value="<?= e($_POST['phone'] ?? '') ?>" required placeholder="+7 (___) ___-__-__"></label>
				<label>E-mail <?php if ($is_price): ?><span class="muted">(необязательно)</span><?php endif; ?>
					<input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>"<?= $is_price ? '' : '' ?>>
				</label>
				<button type="submit" class="btn btn-pri btn-wide"><?= $is_price ? 'Получить прайс' : 'Жду звонка' ?></button>
				<p class="muted small">Нажимая кнопку, вы соглашаетесь на обработку персональных данных.</p>
			</form>
		<?php endif; ?>
	</div>
</div>
