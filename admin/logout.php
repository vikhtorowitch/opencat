<?php
// OpenCat — выход из админки
require __DIR__ . '/_boot.php';
session_destroy();
header('Location: login.php');
exit;
