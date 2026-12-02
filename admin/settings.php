<?php
// OpenCat — настройки сайта
require __DIR__ . '/_inc.php';

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'form');

if (is_post()) {
	check_csrf();

	if ($a === 'clearcache') {
		cache_clear();
		flash('Кэш сайта очищен');
		redirect('settings.php');
	}

	// тестовое письмо: показывает реальную причину, если почта не уходит
	if ($a === 'testmail') {
		$to = trim((string)($_POST['test_to'] ?? ''));
		if ($to === '') $to = setting('notify_email', setting('email'));
		$res = mail_send($to, 'Проверка почты OpenCat',
			"Это тестовое письмо с сайта " . setting('site_name') . ".\n"
			. "Если вы его видите — уведомления о заказах и сообщениях будут приходить.\n\n"
			. 'Время: ' . now(),
			['context' => 'тест из админки']);
		flash(
			$res['ok']
				? 'Письмо передано на отправку: ' . $to . ' (' . $res['transport'] . ').'
					. (!empty($res['queued']) ? ' Важно: mail() лишь передаёт письмо серверу — проверьте «Спам» и, если письма нет, переключитесь на SMTP.' : ' Проверьте «Спам».')
				: 'Не удалось отправить: ' . $res['error'],
			$res['ok'] ? 'ok' : 'err'
		);
		redirect('settings.php');
	}

	// проверка SMTP-соединения без отправки письма
	if ($a === 'smtpcheck') {
		$probe = mail_smtp_probe();
		$_SESSION['smtp_probe'] = $probe['lines'];
		flash($probe['ok'] ? 'SMTP: соединение и авторизация работают' : 'SMTP: есть проблема, смотрите отчёт ниже', $probe['ok'] ? 'ok' : 'err');
		redirect('settings.php');
	}

	if ($a === 'save') {
		// текстовые настройки
		$keys = ['site_name', 'site_url', 'meta_title_tpl', 'meta_desc_default', 'home_title', 'home_text',
			'phone', 'email', 'address', 'worktime', 'notify_email', 'head_code', 'robots_extra',
			'currency', 'currency_code', 'per_page', 'cache_ttl',
			'mail_transport', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure', 'mail_from'];
		foreach ($keys as $k) setting_save($k, trim($_POST[$k] ?? ''));

		setting_save('cache_enabled', isset($_POST['cache_enabled']) ? '1' : '0');
		setting_save('filter_enabled', isset($_POST['filter_enabled']) ? '1' : '0');
		if ((int)$_POST['per_page'] < 1) setting_save('per_page', '12');
		if ((int)setting('cache_ttl') < 60) setting_save('cache_ttl', '3600');

		// favicon: загрузка/удаление
		if (!empty($_POST['del_favicon'])) favicon_remove();
		if (!empty($_FILES['favicon']['tmp_name']) && is_uploaded_file($_FILES['favicon']['tmp_name'])) {
			$old = favicon_setting();
			$new = favicon_save($_FILES['favicon']);
			if ($new === null) {
				flash('Не удалось обработать иконку: нужен PNG, JPEG, WebP, GIF, SVG или ICO до 2 МБ', 'err');
			} else {
				if ($old !== '' && $old !== $new) {
					$ob = pathinfo($old, PATHINFO_FILENAME);
					foreach ([$old, $ob . '-180.png'] as $n) {
						$p = ROOT . '/uploads/' . $n;
						if (is_file($p)) @unlink($p);
					}
				}
				setting_save('favicon', $new);
				flash('Иконка сайта обновлена');
			}
		}

		// смена пароля
		$np = $_POST['new_pass'] ?? '';
		$np2 = $_POST['new_pass2'] ?? '';
		if ($np !== '' || $np2 !== '') {
			if (strlen($np) < 6) flash('Новый пароль слишком короткий (минимум 6 символов)', 'err');
			elseif ($np !== $np2) flash('Пароли не совпадают', 'err');
			else {
				q("UPDATE users SET pass_hash=? WHERE id=?", [password_hash($np, PASSWORD_DEFAULT), (int)$_SESSION['admin_id']]);
				flash('Пароль изменён');
			}
		}

		cache_clear();
		flash('Настройки сохранены');
		redirect('settings.php');
	}
}

admin_layout_start('Настройки сайта', 'settings');
?>
<form method="post" action="settings.php?a=save" enctype="multipart/form-data">
	<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

	<div class="dash-cols">
		<div class="panel">
			<h2>Основное</h2>
			<label>Название сайта * <input name="site_name" value="<?= e(setting('site_name')) ?>" required></label>
			<label>Адрес сайта (для SEO, canonical и sitemap) <input name="site_url" value="<?= e(setting('site_url')) ?>" placeholder="https://vasdomen.ru"> <span class="muted">начните с https:// и укажите без слеша на конце</span></label>
			<label>Валюта на сайте <input name="currency" value="<?= e(setting('currency', '₽')) ?>" placeholder="₽ или руб."></label>
			<label>Код валюты (для поисковиков, ISO 4217) <input name="currency_code" value="<?= e(setting('currency_code', 'RUB')) ?>"></label>
			<label>Товаров на странице раздела <input type="number" name="per_page" value="<?= e(setting('per_page', '12')) ?>"></label>
		</div>

		<div class="panel">
			<h2>Контакты (в подвале и на странице «Контакты»)</h2>
			<label>Телефон <input name="phone" value="<?= e(setting('phone')) ?>"></label>
			<label>E-mail <input name="email" value="<?= e(setting('email')) ?>"></label>
			<label>Адрес <input name="address" value="<?= e(setting('address')) ?>"></label>
			<label>Режим работы <input name="worktime" value="<?= e(setting('worktime')) ?>"></label>
			<label>E-mail для уведомлений о заказах и сообщениях <input name="notify_email" value="<?= e(setting('notify_email')) ?>" placeholder="если пусто — используется E-mail выше"></label>
		</div>
	</div>

	<div class="dash-cols">
		<div class="panel">
			<h2>Главная страница</h2>
			<label>Заголовок <input name="home_title" value="<?= e(setting('home_title', 'Добро пожаловать!')) ?>"></label>
			<label>Текст приветствия <textarea name="home_text" rows="3"><?= e(setting('home_text')) ?></textarea></label>
		</div>

		<div class="panel">
			<h2>SEO по умолчанию</h2>
			<label>Шаблон title страниц <input name="meta_title_tpl" value="<?= e(setting('meta_title_tpl', '{title} — {site}')) ?>"> <span class="muted">{title} — название страницы, {site} — название сайта</span></label>
			<label>Description по умолчанию (главная) <textarea name="meta_desc_default" rows="2"><?= e(setting('meta_desc_default')) ?></textarea> <span class="muted">используется на главной, если у неё нет своего описания; на остальных страницах описание берётся из их текста</span></label>
			<label>Дополнительные строки для robots.txt <textarea name="robots_extra" rows="2"><?= e(setting('robots_extra')) ?></textarea></label>
		</div>
	</div>

	<div class="panel">
		<h2>Почта и уведомления</h2>
		<label>Как отправлять письма
			<select name="mail_transport">
				<option value="mail" <?= setting('mail_transport', 'mail') !== 'smtp' ? 'selected' : '' ?>>Функцией mail() хостинга</option>
				<option value="smtp" <?= setting('mail_transport') === 'smtp' ? 'selected' : '' ?>>Через SMTP-сервер (надёжнее)</option>
			</select>
		</label>
		<p class="muted small" style="margin:4px 0 10px">Если письма не приходят, переключитесь на SMTP — многие хостинги отбивают mail() без настроенного sendmail.</p>
		<details class="muted small" style="margin:0 0 12px">
			<summary style="cursor:pointer">Что проверить в ISPmanager, если письма не доходят</summary>
			<ul style="margin:8px 0 0 18px;padding:0;line-height:1.6">
				<li><strong>Почтовые ящики</strong> → у домена сайта должен быть ящик; его логин и пароль подходят для SMTP.</li>
				<li><strong>SMTP</strong>: сервер <code>mail.<?= e(mail_domain()) ?></code> или <code><?= e(mail_domain()) ?></code>, порт <code>465</code> с «SSL» либо <code>587</code> с «STARTTLS».</li>
				<li><strong>Почтовые домены</strong> → включить <strong>DKIM</strong> и проверить <strong>SPF</strong> (<code>v=spf1 a mx ip4:IP_СЕРВЕРА ~all</code>); без них письма уходят в спам или отбиваются.</li>
				<li><strong>Лимиты</strong> → «Ограничения» / «Почта»: сколько писем в час разрешено домену.</li>
				<li>Если отправляете на Gmail/Яндекс с нового IP — первые письма часто отбиваются; для проверки используйте ящик на своём домене.</li>
			</ul>
		</details>
		<div class="user-form">
			<label>SMTP-сервер <input name="smtp_host" value="<?= e(setting('smtp_host')) ?>" placeholder="smtp.yandex.ru"></label>
			<label>Порт <input type="number" name="smtp_port" value="<?= e(setting('smtp_port', '587')) ?>" placeholder="587"></label>
			<label>Шифрование
				<select name="smtp_secure">
					<option value="" <?= setting('smtp_secure') === '' ? 'selected' : '' ?>>нет</option>
					<option value="tls" <?= setting('smtp_secure') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
					<option value="ssl" <?= setting('smtp_secure') === 'ssl' ? 'selected' : '' ?>>SSL (465)</option>
				</select>
			</label>
			<label>Логин <input name="smtp_user" value="<?= e(setting('smtp_user')) ?>" autocomplete="off"></label>
			<label>Пароль <input type="password" name="smtp_pass" value="<?= e(setting('smtp_pass')) ?>" autocomplete="new-password"></label>
			<label>Адрес отправителя <input name="mail_from" value="<?= e(setting('mail_from')) ?>" placeholder="no-reply@<?= e(mail_domain()) ?>"> <span class="muted">пусто — no-reply@домен сайта</span></label>
		</div>

		<h3 style="margin:18px 0 8px;font-size:14px">Проверка</h3>
		<table class="checks">
			<tbody>
			<?php foreach (mail_diagnostics() as [$label, $value, $ok]): ?>
			<tr>
				<td><?= e($label) ?></td>
				<td class="muted"><?= e($value) ?></td>
				<td class="ta-r"><span class="<?= $ok ? 'check-ok' : 'check-bad' ?>"><?= $ok ? '✓' : '✕' ?></span></td>
			</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>

	<div class="dash-cols">
		<div class="panel">
			<h2>Кэш страниц (важно для слабого хостинга)</h2>
			<label class="check"><input type="checkbox" name="cache_enabled" value="1" <?= setting('cache_enabled', '1') === '1' ? 'checked' : '' ?>> Включить кэш готовых страниц</label>
			<label>Время жизни кэша, секунд <input type="number" name="cache_ttl" value="<?= e(setting('cache_ttl', '3600')) ?>"> <span class="muted">кэш сбрасывается автоматически при любом изменении в админке</span></label>
		</div>

		<div class="panel">
			<h2>Фильтр в каталоге</h2>
			<label class="check"><input type="checkbox" name="filter_enabled" value="1" <?= setting('filter_enabled', '1') === '1' ? 'checked' : '' ?>> Показывать фильтр по параметрам в разделах каталога</label>
			<p class="muted" style="margin:6px 0 0">Сами параметры задаются для каждого раздела: «Каталог товаров» → «Параметры».
			Вид фильтра можно изменить в шаблоне <code>filter.php</code> текущего набора: «Наборы шаблонов».</p>
		</div>
	</div>

	<div class="panel">
		<h2>Вставки в код</h2>
		<label>Код перед &lt;/head&gt; (Метрика, Analytics и т.п.) <textarea name="head_code" rows="4"><?= e(setting('head_code')) ?></textarea> <span class="muted">вставляется как есть — осторожно, ошибки здесь видны на всех страницах</span></label>
	</div>

	<div class="panel">
		<h2>Иконка сайта (favicon)</h2>
		<div class="favicon-box">
			<div class="favicon-preview">
				<img src="<?= e(favicon_url()) ?>" alt="favicon" width="48" height="48">
				<div class="muted" style="font-size:12px;margin-top:6px"><?= favicon_is_custom() ? 'своя иконка' : 'по умолчанию' ?></div>
			</div>
			<div class="favicon-fields">
				<?php
				$favFile = favicon_path();
				$favRel = str_replace('\\', '/', substr($favFile, strlen(ROOT) + 1));
				$favSize = is_file($favFile) ? filesize($favFile) : 0;
				$favTime = is_file($favFile) ? filemtime($favFile) : 0;
				?>
				<p class="muted" style="margin-top:0">
					Сейчас отдаётся: <code><?= e($favRel) ?></code><?php if ($favSize): ?> — <?= number_format($favSize / 1024, 1) ?> КБ, изменён <?= date('d.m.Y H:i', $favTime) ?><?php endif; ?>
					<?php if (favicon_is_custom()): ?><br>Чтобы вернуть логотип OpenCat, отметьте «вернуть иконку по умолчанию» и сохраните настройки.<?php endif; ?>
				</p>
				<label>Заменить иконку
					<input type="file" name="favicon" accept=".png,.jpg,.jpeg,.gif,.webp,.svg,.ico,image/*">
					<span class="muted">PNG, JPEG, WebP, GIF, SVG или ICO до 2 МБ. Растровые обрезаются в квадрат (64×64 и 180×180 для iOS).</span>
				</label>
				<?php if (favicon_is_custom()): ?>
				<label class="check"><input type="checkbox" name="del_favicon" value="1"> вернуть иконку по умолчанию</label>
				<?php endif; ?>
				<p class="muted">По умолчанию используется логотип сайта (<code>assets/favicon-site.ico</code>); адрес <code>/favicon.ico</code> отдаётся автоматически.</p>
			</div>
		</div>
	</div>

	<div class="panel">
		<h2>Смена пароля</h2>
		<div class="pass-fields">
			<label>Новый пароль <input type="password" name="new_pass" autocomplete="new-password"></label>
			<label>Повторите пароль <input type="password" name="new_pass2" autocomplete="new-password"></label>
		</div>
		<span class="muted">оставьте оба поля пустыми, чтобы не менять пароль</span>
	</div>

	<button class="btn btn-pri" type="submit">Сохранить настройки</button>
</form>

<div class="panel">
	<h2>Тестовое письмо</h2>
	<p class="muted">Отправит письмо прямо сейчас и покажет результат. Настройки выше нужно сначала сохранить.</p>
	<form method="post" action="settings.php?a=testmail" class="filter-bar">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<label class="inline-label">Кому
			<input name="test_to" value="<?= e(setting('notify_email', setting('email'))) ?>" placeholder="you@example.ru">
		</label>
		<button class="btn btn-pri" type="submit">Отправить тестовое письмо</button>
	</form>
	<form method="post" action="settings.php?a=smtpcheck" class="filter-bar" style="margin-top:8px">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<button class="btn" type="submit">Проверить SMTP-соединение</button>
		<span class="muted small">проверяет только подключение и авторизацию, письмо не отправляет</span>
	</form>
	<?php $probe = $_SESSION['smtp_probe'] ?? null; unset($_SESSION['smtp_probe']); ?>
	<?php if ($probe): ?>
	<div class="update-report" style="margin-top:10px">
		<?php foreach ($probe as $line): ?><div><?= e($line) ?></div><?php endforeach; ?>
	</div>
	<?php endif; ?>
	<?php $mailLog = mail_log_tail(8); ?>
	<?php if ($mailLog): ?>
	<h3 style="margin:14px 0 8px;font-size:14px">Журнал отправки</h3>
	<div class="update-report">
		<?php foreach ($mailLog as $line): ?><div><?= e($line) ?></div><?php endforeach; ?>
	</div>
	<?php else: ?>
	<p class="muted small">Журнал пуст — писем ещё не отправляли.</p>
	<?php endif; ?>
</div>

<?php admin_layout_end(); ?>
