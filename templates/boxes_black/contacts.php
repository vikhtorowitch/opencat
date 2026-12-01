<?php /* contacts.php — контакты и форма обратной связи. Переменные: $errors */ ?>
<h1>Контакты</h1>
<div class="contacts-page">
        <div class="contacts-info">
                <?php if (setting('phone')): ?><p>Телефон: <strong><?= e(setting('phone')) ?></strong></p><?php endif; ?>
                <?php if (setting('email')): ?><p>E-mail: <strong><?= e(setting('email')) ?></strong></p><?php endif; ?>
                <?php if (setting('address')): ?><p>Адрес: <?= e(setting('address')) ?></p><?php endif; ?>
                <?php if (setting('worktime')): ?><p>Режим работы: <?= e(setting('worktime')) ?></p><?php endif; ?>
        </div>

        <h2>Написать нам</h2>
        <?php if ($errors): ?>
        <div class="flash flash-err"><?= e(implode(' ', $errors)) ?></div>
        <?php endif; ?>
        <form method="post" class="contact-form" action="<?= e(url('/contacts')) ?>">
                <input type="hidden" name="csrf" value="<?= e(public_csrf_token()) ?>">
                <input type="hidden" name="ts" value="<?= time() ?>">
                <label>Ваше имя <input type="text" name="name" required></label>
                <label>Телефон или e-mail <input type="text" name="contact" required></label>
                <label>Сообщение <textarea name="message" rows="5" required></textarea></label>
                <input type="text" name="website" class="hp-field" tabindex="-1" autocomplete="off" aria-hidden="true">
                <button type="submit" class="btn btn-pri">Отправить</button>
        </form>
</div>
