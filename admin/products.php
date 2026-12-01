<?php
// OpenCat — разделы и товары объединены в «Каталог товаров» (catalog.php).
// Файл оставлен для старых ссылок и закладок: перенаправляем с сохранением параметров.
require __DIR__ . '/_inc.php';

$a = $_GET['a'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$cat = (int)($_GET['cat'] ?? ($_GET['fc'] ?? 0));

if ($a === 'edit') {
	$to = 'catalog.php?a=prod_edit';
	if ($id) $to .= '&id=' . $id;
	elseif ($cat) $to .= '&cat=' . $cat;
} else {
	$to = 'catalog.php' . ($cat ? '?cat=' . $cat : '');
}

redirect($to);
