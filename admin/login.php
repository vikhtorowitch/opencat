<?php
// OpenCat — вход в админку
require __DIR__ . '/_boot.php';

if (!empty($_SESSION['admin_id'])) {
	header('Location: index.php');
	exit;
}

$err = '';
$lockUntil = (int)($_SESSION['login_lock'] ?? 0);

if (is_post()) {
	check_csrf();
	if ($lockUntil > time()) {
		$err = 'Слишком много неудачных попыток. Подождите ' . ceil(($lockUntil - time()) / 60) . ' мин.';
	} else {
		$u = q1("SELECT * FROM users WHERE login=?", [trim($_POST['login'] ?? '')]);
		if ($u && password_verify($_POST['pass'] ?? '', $u['pass_hash'])) {
			session_regenerate_id(true);
			$_SESSION['admin_id'] = (int)$u['id'];
			unset($_SESSION['login_fails'], $_SESSION['login_lock']);
			header('Location: index.php');
			exit;
		}
		$fails = (int)($_SESSION['login_fails'] ?? 0) + 1;
		$_SESSION['login_fails'] = $fails;
		if ($fails >= 5) $_SESSION['login_lock'] = time() + 600;
		usleep(500000);
		$err = 'Неверный логин или пароль.';
	}
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Вход — <?= e(setting('site_name')) ?></title>
<link rel="stylesheet" href="admin.css">
</head>
<body class="login-body">
<form method="post" class="login-box">
	<h1><?= e(setting('site_name')) ?></h1>
	<p class="muted">Панель управления OpenCat</p>
	<?php if ($err): ?><div class="flash flash-err"><?= e($err) ?></div><?php endif; ?>
	<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
	<label>Логин <input name="login" autofocus required></label>
	<label>Пароль <input type="password" name="pass" required></label>
	<button class="btn btn-pri btn-wide" type="submit">Войти</button>
</form>
</body>
</html>
