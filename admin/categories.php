<?php
// OpenCat — разделы и товары объединены в «Каталог товаров» (catalog.php).
// Файл оставлен для старых ссылок и закладок: перенаправляем с сохранением параметров.
require __DIR__ . '/_inc.php';

$a = $_GET['a'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$parent = (int)($_GET['parent'] ?? 0);
$cat = (int)($_GET['cat'] ?? ($_GET['fc'] ?? 0));

if ($a === 'edit') {
	$to = 'catalog.php?a=cat_edit';
	if ($id) $to .= '&id=' . $id;
	elseif ($parent) $to .= '&parent=' . $parent;
} else {
	$to = 'catalog.php' . ($cat ? '?cat=' . $cat : '');
}

redirect($to);
