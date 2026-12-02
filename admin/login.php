<?php
// OpenCat — вход в админку
require __DIR__ . '/_boot.php';

// уже вошли (по сессии или по cookie) — сразу в панель
if (admin_current_user()) {
	header('Location: index.php');
	exit;
}

$err = '';
$ip = client_ip();
$rlKey = 'login:' . $ip;
$locked = rate_state($rlKey, 900) >= 10 || (int)($_SESSION['login_lock'] ?? 0) > time();

if (is_post()) {
	// Вход: вместо глухой ошибки 400 объясняем причину прямо в форме.
	// Чаще всего это форма из кэша браузера или несохранённая сессия.
	if (!csrf_valid($_POST['csrf'] ?? '')) {
		$sessionAlive = !empty($_SESSION['csrf']);
		$err = $sessionAlive
			? 'Форма устарела. Обновите страницу и войдите снова.'
			: 'Браузер не сохранил сессию (cookie). Разрешите cookie для сайта и попробуйте снова.';
		// не выходим: ниже форма отрисуется заново с новым токеном
	} elseif ($locked) {
		$err = 'Слишком много неудачных попыток. Попробуйте через несколько минут.';
	} else {
		$u = q1("SELECT * FROM users WHERE login=?", [trim($_POST['login'] ?? '')]);
		if ($u && isset($u['is_active']) && !$u['is_active']) {
			rate_state($rlKey, 900, true);
			$err = 'Учётная запись отключена. Обратитесь к администратору.';
		} elseif ($u && password_verify($_POST['pass'] ?? '', $u['pass_hash'])) {
			// старый токен принимаем ещё раз: форма могла быть открыта до входа
			csrf_rotate();
			session_regenerate_id(true);
			$_SESSION['admin_id'] = (int)$u['id'];
			// резервный вход: работает, даже если PHP не сохраняет сессии
			admin_auth_remember($u);
			unset($_SESSION['login_fails'], $_SESSION['login_lock']);
			rate_reset($rlKey);
			header('Location: index.php');
			exit;
		}
		rate_state($rlKey, 900, true);
		$fails = (int)($_SESSION['login_fails'] ?? 0) + 1;
		$_SESSION['login_fails'] = $fails;
		if ($fails >= 5) $_SESSION['login_lock'] = time() + 600;
		$err = 'Неверный логин или пароль.';
	}
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Вход — <?= e(setting('site_name')) ?></title>
<link rel="icon" href="<?= e(favicon_url()) ?>" type="<?= e(favicon_mime(favicon_path())) ?>">
<link rel="stylesheet" href="admin.css?v=<?= (int)(@filemtime(__DIR__ . '/admin.css') ?: 1) ?>">
</head>
<body class="login-body">
<form method="post" class="login-box">
	<img src="<?= e(root_base()) ?>/assets/logo.png" alt="OpenCat" width="56" height="56" class="login-logo">
	<h1><?= e(setting('site_name')) ?></h1>
	<p class="muted">Панель управления OpenCat</p>
	<?php if ($err): ?><div class="flash flash-err"><?= e($err) ?></div><?php endif; ?>
	<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
	<label>Логин <input name="login" autofocus required></label>
	<label>Пароль <input type="password" name="pass" required></label>
	<button class="btn btn-pri btn-wide" type="submit">Войти</button>
	<p class="muted" style="margin:14px 0 0;font-size:11.5px;text-align:center">
		OpenCat <?= e(function_exists('app_version') ? app_version() : '') ?>
		<?php if (empty($GLOBALS['session_ok'])): ?>
			· сессии PHP недоступны, вход через защищённую cookie
		<?php endif; ?>
	</p>
</form>
</body>
</html>
