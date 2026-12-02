<?php
// OpenCat — выход из админки
require __DIR__ . '/_boot.php';
admin_auth_forget();
$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
