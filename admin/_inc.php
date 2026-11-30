<?php
// OpenCat — подключение с обязательной проверкой входа
require __DIR__ . '/_boot.php';

if (empty($_SESSION['admin_id'])) {
	header('Location: login.php');
	exit;
}
$ADMIN_USER = q1("SELECT * FROM users WHERE id=?", [(int)$_SESSION['admin_id']]);
if (!$ADMIN_USER) {
	session_destroy();
	header('Location: login.php');
	exit;
}
