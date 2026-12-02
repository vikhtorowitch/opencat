<?php
// OpenCat — авторизация админки: сессия + резервная подписанная cookie.
//
// На части shared-хостингов PHP не сохраняет сессии (нет прав на
// session.save_path, агрессивный кэш, прокси). Тогда вход «не держится»:
// форма уходит, а следующий запрос снова не авторизован. Здесь кроме сессии
// ставится подписанная cookie (HMAC), поэтому админка работает и в таком случае.
// Подпись включает хеш пароля: смена пароля автоматически отзывает все входы.

const ADMIN_AUTH_COOKIE = 'oc_auth';
const ADMIN_AUTH_TTL = 604800; // 7 дней

/** Подпись входа: uid.exp + HMAC(uid.exp.hash, секрет) */
function admin_auth_sign(int $uid, int $exp, string $passHash): string {
	$data = $uid . '.' . $exp;
	$sig = hash_hmac('sha256', $data . '.' . substr($passHash, 0, 32), csrf_secret());
	return rtrim(strtr(base64_encode($data . '.' . $sig), '+/', '-_'), '=');
}

/** Разобрать и проверить cookie. Возвращает uid или 0. */
function admin_auth_parse(string $cookie, string $passHash): int {
	if ($cookie === '' || strlen($cookie) > 300) return 0;
	$raw = base64_decode(strtr($cookie, '-_', '+/'), true);
	if ($raw === false) return 0;
	$parts = explode('.', $raw);
	if (count($parts) !== 3) return 0;
	[$uid, $exp, $sig] = $parts;
	if (!ctype_digit($uid) || !ctype_digit($exp)) return 0;
	if ((int)$exp < time()) return 0;
	$want = hash_hmac('sha256', $uid . '.' . $exp . '.' . substr($passHash, 0, 32), csrf_secret());
	return hash_equals($want, $sig) ? (int)$uid : 0;
}

/** Выдать cookie входа */
function admin_auth_remember(array $user): void {
	$uid = (int)($user['id'] ?? 0);
	$hash = (string)($user['pass_hash'] ?? '');
	if ($uid <= 0 || $hash === '') return;
	$exp = time() + ADMIN_AUTH_TTL;
	$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
	setcookie(ADMIN_AUTH_COOKIE, admin_auth_sign($uid, $exp, $hash), [
		'expires' => $exp, 'path' => '/', 'samesite' => 'Lax',
		'httponly' => true, 'secure' => $secure,
	]);
}

/** Забыть cookie входа (выход) */
function admin_auth_forget(): void {
	$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
	setcookie(ADMIN_AUTH_COOKIE, '', [
		'expires' => time() - 3600, 'path' => '/', 'samesite' => 'Lax',
		'httponly' => true, 'secure' => $secure,
	]);
	unset($_COOKIE[ADMIN_AUTH_COOKIE]);
}

/**
 * Текущий администратор: сначала сессия, затем cookie.
 * Возвращает строку пользователя или null. Попутно восстанавливает сессию.
 */
function admin_current_user(): ?array {
	$uid = (int)($_SESSION['admin_id'] ?? 0);
	if ($uid > 0) {
		$u = q1("SELECT * FROM users WHERE id=?", [$uid]);
		if ($u) return $u;
		// пользователя удалили — сессия недействительна
		unset($_SESSION['admin_id']);
	}

	$cookie = (string)($_COOKIE[ADMIN_AUTH_COOKIE] ?? '');
	if ($cookie === '') return null;

	// uid зашит в подписи, но проверить его можно только зная хеш пароля,
	// поэтому перебираем по id из cookie: сначала быстрый путь через payload
	$raw = base64_decode(strtr($cookie, '-_', '+/'), true);
	if ($raw === false) return null;
	$parts = explode('.', $raw);
	$uid = (int)($parts[0] ?? 0);
	if ($uid <= 0) return null;

	$u = q1("SELECT * FROM users WHERE id=?", [$uid]);
	if (!$u) { admin_auth_forget(); return null; }
	if (isset($u['is_active']) && !$u['is_active']) { admin_auth_forget(); return null; }
	if (admin_auth_parse($cookie, (string)$u['pass_hash']) !== $uid) { admin_auth_forget(); return null; }

	// вход по cookie: восстанавливаем сессию, если она вообще работает
	$_SESSION['admin_id'] = $uid;
	return $u;
}
