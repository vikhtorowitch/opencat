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
// учётная запись отключена — сессия больше не действует
if (isset($ADMIN_USER['is_active']) && !$ADMIN_USER['is_active']) {
	session_destroy();
	header('Location: login.php');
	exit;
}

// права: страница = раздел; дашборд (index.php) открыт всем вошедшим,
// остальные разделы — только разрешённые. users.php — только полным админам.
$page_section = basename($_SERVER['SCRIPT_NAME'] ?? '', '.php');
if ($page_section === 'upload') {
	// загрузка картинок для редактора — тем, кто может править контент или шаблоны
	$canUpload = admin_is_full();
	foreach (['catalog', 'pages', 'news', 'templates'] as $s) if (admin_can($s)) $canUpload = true;
	if (!$canUpload) admin_guard('upload', is_post());
} elseif ($page_section !== '' && $page_section !== 'index' && $page_section !== 'login' && $page_section !== 'logout') {
	admin_guard($page_section, is_ajax());
}
