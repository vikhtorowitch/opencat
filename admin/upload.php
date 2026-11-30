<?php
// OpenCat — загрузка изображений (для WYSIWYG-редактора)
require __DIR__ . '/_inc.php';

header('Content-Type: application/json; charset=utf-8');

function json_out(array $d): void {
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
}

if (!is_post()) json_out(['ok' => false, 'error' => 'Метод не POST']);
if (!csrf_valid($_POST['csrf'] ?? '')) json_out(['ok' => false, 'error' => 'Недействительный CSRF-токен. Обновите страницу с редактором.']);
if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) {
        json_out(['ok' => false, 'error' => 'Файл не выбран']);
}
if (!img_allowed($_FILES['file']['tmp_name'])) json_out(['ok' => false, 'error' => 'Можно загружать только изображения (JPG, PNG, GIF, WebP)']);

$name = img_process($_FILES['file']['tmp_name']);
if (!$name) json_out(['ok' => false, 'error' => 'Не удалось обработать изображение']);

json_out([
        'ok' => true,
        'url' => root_base() . '/uploads/' . $name,
        'name' => $name,
]);
