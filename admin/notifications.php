<?php
// OpenCat — уведомления в админке (PWA + Web Push)
require __DIR__ . '/_inc.php';
// core/push.php уже подключён в _boot.php

$a = (string)($_POST['a'] ?? $_GET['a'] ?? 'form');

// ---------- действия ----------
if (is_post()) {
	check_csrf();

	if ($a === 'toggle') {
		$on = !empty($_POST['enabled']);
		setting_save('push_enabled', $on ? '1' : '0');
		flash($on ? 'Уведомления включены' : 'Уведомления выключены', 'ok');
		redirect('notifications.php');
	}

	if ($a === 'subscribe') {
		$b = json_decode((string)($_POST['sub'] ?? ''), true);
		if (!is_array($b)) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['ok' => false, 'error' => 'Некорректные данные подписки'], JSON_UNESCAPED_UNICODE);
			exit;
		}
		$endpoint = (string)($b['endpoint'] ?? '');
		$keys = (array)($b['keys'] ?? []);
		$id = push_sub_save(
			$endpoint,
			(string)($keys['p256dh'] ?? ''),
			(string)($keys['auth'] ?? ''),
			(int)($ADMIN_USER['id'] ?? 0),
			(string)($_SERVER['HTTP_USER_AGENT'] ?? '')
		);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($id ? ['ok' => true, 'id' => $id] : ['ok' => false, 'error' => 'Не удалось сохранить подписку'], JSON_UNESCAPED_UNICODE);
		exit;
	}

	if ($a === 'unsubscribe') {
		$b = json_decode((string)($_POST['sub'] ?? ''), true);
		$endpoint = is_array($b) ? (string)($b['endpoint'] ?? '') : '';
		if ($endpoint !== '') push_sub_delete_by_endpoint($endpoint);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
		exit;
	}

	if ($a === 'delete') {
		push_sub_delete((int)($_POST['id'] ?? 0));
		flash('Устройство удалено из списка', 'ok');
		redirect('notifications.php');
	}

	if ($a === 'test') {
		$res = push_send_all([
			'title' => 'Проверка уведомлений',
			'body' => 'Если вы видите это сообщение — уведомления работают.',
			'url' => root_base() . '/admin/',
			'tag' => 'opencat-test',
		]);
		$msg = 'Отправлено: ' . $res['sent'] . ', ошибок: ' . $res['failed'];
		if ($res['removed']) $msg .= ', удалено мёртвых подписок: ' . $res['removed'];
		if ($res['errors']) $msg .= '. ' . implode('; ', array_slice($res['errors'], 0, 3));
		flash($msg, $res['sent'] > 0 ? 'ok' : 'err');
		redirect('notifications.php');
	}
}

$enabled = push_enabled();
$publicKey = $enabled ? push_public_key() : '';
$subs = push_subscriptions();
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
	|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$hasCurl = function_exists('curl_init');
$canKeys = push_public_key() !== '';

admin_layout_start('Уведомления', 'notifications');
?>

<div class="panel">
	<h2>Уведомления о событиях сайта</h2>
	<p class="muted">
		Новые заказы, сообщения и заявки приходят как push-уведомления на телефон или компьютер.
		Работает и на Android, и на iPhone — для iPhone нужно добавить панель на экран «Домой».
	</p>

	<?php if (!$https): ?>
	<div class="flash flash-err">
		Уведомления требуют HTTPS: сейчас сайт открыт по HTTP. Включите SSL на хостинге.
	</div>
	<?php endif; ?>

	<?php if (!$hasCurl): ?>
	<div class="flash flash-err">
		На сервере нет расширения <code>curl</code> — отправка уведомлений невозможна. Включите его в настройках PHP.
	</div>
	<?php endif; ?>

	<?php if ($enabled && !$canKeys): ?>
	<div class="flash flash-err">
		Не удалось создать ключи VAPID: OpenSSL не нашёл свой конфиг. Напишите хостеру или включите
		<code>openssl</code> с корректным <code>openssl.cnf</code>.
	</div>
	<?php endif; ?>

	<form method="post" class="push-toggle">
		<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
		<input type="hidden" name="a" value="toggle">
		<label class="check">
			<input type="checkbox" name="enabled" value="1" <?= $enabled ? 'checked' : '' ?> onchange="this.form.submit()">
			<strong>Уведомления включены</strong>
		</label>
		<span class="muted">
			<?= $enabled ? 'Сайт отправляет push-уведомления на подключённые устройства.' : 'По умолчанию выключено — ничего не отправляется.' ?>
		</span>
	</form>
</div>

<?php if ($enabled && $publicKey !== ''): ?>
<div class="panel">
	<h2>Это устройство</h2>

	<div id="push-state" class="push-state" data-state="checking">
		<span class="push-dot"></span>
		<span class="push-text">Проверяем поддержку…</span>
	</div>

	<div class="push-actions">
		<button type="button" class="btn btn-pri" id="push-enable" hidden>Включить на этом устройстве</button>
		<button type="button" class="btn" id="push-disable" hidden>Отключить на этом устройстве</button>
		<button type="button" class="btn" id="push-test" hidden>Отправить тестовое</button>
	</div>

	<p class="muted small" id="push-hint"></p>
</div>
<?php endif; ?>

<div class="panel">
	<h2>Установка на телефон</h2>
	<div class="push-install-cols">
		<div>
			<strong>Android (Chrome)</strong>
			<ol>
				<li>Откройте эту страницу в Chrome.</li>
				<li>Меню ⋮ → «Установить приложение» (или «Добавить на главный экран»).</li>
				<li>Откройте установленную панель и нажмите «Включить на этом устройстве».</li>
			</ol>
		</div>
		<div>
			<strong>iPhone / iPad (iOS 16.4+)</strong>
			<ol>
				<li>Откройте панель <em>в Safari</em> (не в Chrome).</li>
				<li>Кнопка «Поделиться» → «На экран Домой» → «Добавить».</li>
				<li>Запустите панель с иконки и нажмите «Включить на этом устройстве».</li>
			</ol>
			<p class="muted small">В обычной вкладке Safari уведомлений на iPhone не будет — только с иконки.</p>
		</div>
	</div>
</div>

<?php if ($enabled && $publicKey !== ''): ?>
<script>
(function () {
	var PUBLIC_KEY = <?= json_encode($publicKey) ?>;
	var CSRF = <?= json_encode(csrf_token()) ?>;
	var ENDPOINT = 'notifications.php';
	var stateBox = document.getElementById('push-state');
	var textEl = stateBox.querySelector('.push-text');
	var btnOn = document.getElementById('push-enable');
	var btnOff = document.getElementById('push-disable');
	var btnTest = document.getElementById('push-test');
	var hint = document.getElementById('push-hint');

	function setState(kind, text) {
		stateBox.setAttribute('data-state', kind);
		textEl.textContent = text;
	}

	function b64ToUint8(b64) {
		var pad = '='.repeat((4 - b64.length % 4) % 4);
		var s = (b64 + pad).replace(/-/g, '+').replace(/_/g, '/');
		var raw = atob(s);
		var out = new Uint8Array(raw.length);
		for (var i = 0; i < raw.length; i++) out[i] = raw.charCodeAt(i);
		return out;
	}

	function post(action, payload) {
		var body = new FormData();
		body.append('csrf', CSRF);
		body.append('a', action);
		body.append('sub', JSON.stringify(payload || {}));
		return fetch(ENDPOINT, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { return r.json(); });
	}

	var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
		(navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var standalone = window.matchMedia('(display-mode: standalone)').matches ||
		navigator.standalone === true;

	if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
		setState('unsupported', 'Браузер не поддерживает push-уведомления');
		if (isIOS && !standalone) {
			hint.textContent = 'На iPhone уведомления работают только после добавления панели на экран «Домой» (Safari → Поделиться → На экран Домой).';
		}
		return;
	}

	if (isIOS && !standalone) {
		setState('install', 'Сначала добавьте панель на экран «Домой»');
		hint.textContent = 'Откройте эту страницу в Safari → «Поделиться» → «На экран Домой», затем запустите с иконки. В обычной вкладке iOS уведомления не поддерживаются.';
		return;
	}

	navigator.serviceWorker.register(<?= json_encode(root_base() . '/admin/sw.php') ?>, { scope: <?= json_encode(root_base() . '/admin/') ?> })
		.then(function (reg) {
			return reg.pushManager.getSubscription().then(function (sub) {
				return { reg: reg, sub: sub };
			});
		})
		.then(function (r) {
			if (r.sub) {
				setState('on', 'Уведомления включены на этом устройстве');
				btnOff.hidden = false;
				btnTest.hidden = false;
				hint.textContent = 'Разрешение уже выдано. Отключить можно кнопкой выше.';
			} else {
				var perm = Notification.permission;
				if (perm === 'denied') {
					setState('denied', 'Уведомления запрещены в настройках браузера');
					hint.textContent = 'Разрешение отклонено ранее. Его нужно вернуть в настройках сайта в браузере (значок замка рядом с адресом).';
				} else {
					setState('off', 'Уведомления выключены на этом устройстве');
					btnOn.hidden = false;
					hint.textContent = 'Нажмите кнопку — браузер спросит разрешение.';
				}
			}
		})
		.catch(function (e) {
			setState('error', 'Не удалось подключить service worker');
			hint.textContent = String(e && e.message ? e.message : e);
		});

	btnOn.addEventListener('click', function () {
		btnOn.disabled = true;
		Notification.requestPermission().then(function (perm) {
			if (perm !== 'granted') {
				btnOn.disabled = false;
				setState('denied', perm === 'denied' ? 'Разрешение отклонено' : 'Разрешение не выдано');
				return;
			}
			navigator.serviceWorker.ready.then(function (reg) {
				return reg.pushManager.subscribe({
					userVisibleOnly: true,
					applicationServerKey: b64ToUint8(PUBLIC_KEY)
				});
			}).then(function (sub) {
				return post('subscribe', sub.toJSON()).then(function (res) {
					if (!res.ok) throw new Error(res.error || 'ошибка сохранения');
					setState('on', 'Уведомления включены на этом устройстве');
					btnOn.hidden = true;
					btnOn.disabled = false;
					btnOff.hidden = false;
					btnTest.hidden = false;
					hint.textContent = 'Готово. Проверьте кнопкой «Отправить тестовое».';
				});
			}).catch(function (e) {
				btnOn.disabled = false;
				setState('error', 'Не удалось включить');
				hint.textContent = String(e && e.message ? e.message : e);
			});
		});
	});

	btnOff.addEventListener('click', function () {
		navigator.serviceWorker.ready.then(function (reg) {
			return reg.pushManager.getSubscription();
		}).then(function (sub) {
			if (!sub) return null;
			var payload = sub.toJSON();
			return sub.unsubscribe().then(function () { return post('unsubscribe', payload); });
		}).then(function () {
			setState('off', 'Уведомления выключены на этом устройстве');
			btnOff.hidden = true;
			btnTest.hidden = true;
			btnOn.hidden = false;
			hint.textContent = 'Подписка удалена. Включить снова можно кнопкой выше.';
		});
	});

	btnTest.addEventListener('click', function () {
		btnTest.disabled = true;
		post('test', {}).then(function (res) {
			btnTest.disabled = false;
			hint.textContent = res && res.ok === false ? 'Ошибка отправки' : 'Тестовое уведомление отправлено — проверьте телефон.';
		});
	});
})();
</script>
<?php endif; ?>

<div class="panel">
	<h2>Подключённые устройства (<?= count($subs) ?>)</h2>
	<?php if (!$subs): ?>
	<p class="muted">Пока ни одного. Включите уведомления на телефоне или компьютере — устройство появится здесь.</p>
	<?php else: ?>
	<table class="files-table">
		<thead>
			<tr><th>Устройство</th><th>Добавлено</th><th>Последняя отправка</th><th class="ta-r">Действия</th></tr>
		</thead>
		<tbody>
		<?php foreach ($subs as $s): ?>
			<tr>
				<td>
					<?= e($s['user_agent'] ?: 'Неизвестное устройство') ?>
					<?php if (!empty($s['fails'])): ?><br><span class="muted small">ошибок подряд: <?= (int)$s['fails'] ?></span><?php endif; ?>
				</td>
				<td class="muted"><?= e(substr((string)$s['created_at'], 0, 16)) ?></td>
				<td class="muted"><?= $s['last_ok_at'] ? e(substr((string)$s['last_ok_at'], 0, 16)) : '—' ?></td>
				<td class="ta-r">
					<form method="post" class="inline" onsubmit="return confirm('Удалить это устройство? Уведомления на него приходить не будут.');">
						<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
						<input type="hidden" name="a" value="delete">
						<input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
						<button type="submit" class="btn btn-sm">Удалить</button>
					</form>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
</div>

<div class="panel">
	<h2>Как это работает</h2>
	<ul class="muted">
		<li>Уведомление приходит, когда на сайте появляется новый заказ, сообщение или заявка.</li>
		<li>Нажатие на уведомление открывает нужный раздел админки.</li>
		<li>Подписка привязана к браузеру и устройству. Одно устройство — одна строка в списке.</li>
		<li>Если устройство долго не отвечает, оно удаляется автоматически.</li>
		<li>Почтовые уведомления продолжают работать независимо от push.</li>
	</ul>
</div>

<?php admin_layout_end(); ?>
