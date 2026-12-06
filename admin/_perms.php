<?php
// OpenCat — права администраторов: кто какие разделы админки может открывать.
// Подключается из _boot.php после core/functions.php.

/** Разделы админки, которые можно разрешать по отдельности */
function admin_sections(): array {
	return [
		'catalog'   => 'Каталог товаров',
		'pages'     => 'Страницы',
		'news'      => 'Новости',
		'orders'    => 'Заказы',
		'messages'  => 'Сообщения',
		'settings'  => 'Настройки',
		'templates' => 'Наборы шаблонов',
		'redirects' => 'Редиректы',
		'backup'    => 'Бэкап',
		'update'    => 'Обновление',
		'api'       => 'API для агентов',
		'notifications' => 'Уведомления',
	];
}

/** Группы разделов для формы (для читаемости) */
function admin_section_groups(): array {
	return [
		'Контент' => ['catalog', 'pages', 'news'],
		'Продажи' => ['orders', 'messages'],
		'Система' => ['settings', 'templates', 'redirects', 'backup', 'update', 'api', 'notifications'],
	];
}

/**
 * Права пользователя: ['*'] или список разделов.
 * Пустое поле perms у старых учётных записей = полный доступ.
 */
function admin_perms(?array $user = null): array {
	$u = $user ?? ($GLOBALS['ADMIN_USER'] ?? null);
	if (!$u) return [];
	$raw = trim((string)($u['perms'] ?? ''));
	if ($raw === '') return ['*'];
	$p = json_decode($raw, true);
	if (!is_array($p)) return ['*'];
	$p = array_values(array_unique(array_map('strval', $p)));
	return $p ?: [];
}

function admin_is_full(?array $user = null): bool {
	return in_array('*', admin_perms($user), true);
}

/** Можно ли открывать раздел. Дашборд и управление пользователями — только полным админам. */
function admin_can(string $section, ?array $user = null): bool {
	if ($section === 'users') return admin_is_full($user);
	return admin_is_full($user) || in_array($section, admin_perms($user), true);
}

/** Запрос идёт из скрипта (fetch/XHR), а не обычной навигацией */
function is_ajax(): bool {
	return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
		|| strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}

/**
 * Не пустить в раздел. Для страниц — сообщение и возврат на дашборд,
 * для AJAX ($json) — ответ 403 в JSON.
 */
function admin_guard(string $section, bool $json = false): void {
	if (admin_can($section)) return;
	http_response_code(403);
	if ($json) {
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['ok' => false, 'error' => 'Доступ запрещён'], JSON_UNESCAPED_UNICODE);
		exit;
	}
	if (function_exists('flash')) flash('У вас нет доступа к разделу «' . (admin_sections()[$section] ?? $section) . '»', 'err');
	header('Location: index.php');
	exit;
}

/** Краткое описание прав для списка */
function admin_perms_label(?array $user = null): string {
	$p = admin_perms($user);
	if (in_array('*', $p, true)) return 'Полный доступ';
	$names = admin_sections();
	$out = [];
	foreach ($p as $s) if (isset($names[$s])) $out[] = $names[$s];
	if (!$out) return 'Нет доступа';
	return implode(', ', array_slice($out, 0, 3)) . (count($out) > 3 ? ' и др.' : '');
}
