<?php
// OpenCat — общие функции

function e(?string $s): string {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function now(): string {
	return date('Y-m-d H:i:s');
}

function is_post(): bool {
	return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirect(string $to): void {
	header('Location: ' . $to);
	exit;
}

/**
 * Заголовки безопасности для всех ответов. Вызывается один раз на запрос —
 * во фронте и в админке (до любого вывода).
 */
function security_headers(): void {
	static $done = false;
	if ($done) return;
	$done = true;
	header('X-Content-Type-Options: nosniff');
	header('X-Frame-Options: SAMEORIGIN');
	header('Referrer-Policy: strict-origin-when-cross-origin');
	header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
	if ($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
	// базовый CSP: без инлайн-скриптов из чужих источников, всё своё; head_code и
	// счетчики могут добавлять инлайн — потому только report-эффективные директивы
	// не блокируем, ограничиваем источники объектов и фреймов
	header("Content-Security-Policy: object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}

/**
 * Записать фатальную ошибку в cache/last-error.log — на хостинге с выключенным
 * display_errors это единственный способ узнать причину 500. Файл читается
 * в админке на странице «Обновление».
 */
function fatal_log_register(): void {
	static $done = false;
	if ($done) return;
	$done = true;
	register_shutdown_function(function (): void {
		$e = error_get_last();
		if (!$e || !in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) return;
		$dir = ROOT . '/cache';
		if (!is_dir($dir)) @mkdir($dir, 0755, true);
		$line = date('Y-m-d H:i:s') . ' ' . ($_SERVER['REQUEST_URI'] ?? '?') . ' — '
			. $e['message'] . ' in ' . str_replace('\\', '/', $e['file']) . ':' . $e['line'] . "\n";
		@file_put_contents($dir . '/last-error.log', $line, FILE_APPEND | LOCK_EX);
		// файл с ошибками не должен расти бесконечно
		$f = $dir . '/last-error.log';
		if (is_file($f) && filesize($f) > 256 * 1024) @file_put_contents($f, mb_substr((string)@file_get_contents($f), -128 * 1024));
		// авторизованному администратору показываем причину прямо на экране:
		// на хостинге без доступа к логам иначе 500 не диагностировать
		if (!empty($_SESSION['admin_id']) && !headers_sent()) {
			header('Content-Type: text/html; charset=utf-8', true, 500);
			echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>OpenCat — ошибка</title>'
				. '<style>body{font-family:system-ui,Arial,sans-serif;background:#f8fafc;padding:40px;color:#1e293b}'
				. '.box{max-width:900px;background:#fff;border:1px solid #fecaca;border-radius:12px;padding:24px}'
				. 'h1{color:#b91c1c;font-size:20px}pre{background:#fef2f2;padding:14px;border-radius:8px;white-space:pre-wrap;font-size:13px}'
				. '.muted{color:#64748b;font-size:13px}</style></head><body><div class="box">'
				. '<h1>Ошибка PHP на сервере</h1><pre>' . htmlspecialchars($e['message'], ENT_QUOTES, 'UTF-8') . "\n"
				. htmlspecialchars(str_replace('\\', '/', $e['file']), ENT_QUOTES, 'UTF-8') . ':' . (int)$e['line'] . '</pre>'
				. '<p class="muted">Скопируйте этот текст и отправьте разработчику. Запись также сохранена в cache/last-error.log.</p>'
				. '<p><a href="index.php">← Назад в панель</a></p></div></body></html>';
		}
	});
}

/** Последние записи об ошибках (для страницы диагностики) */
function fatal_log_tail(int $lines = 20): array {
	$f = ROOT . '/cache/last-error.log';
	if (!is_file($f)) return [];
	$rows = array_values(array_filter(explode("\n", (string)@file_get_contents($f))));
	return array_slice(array_reverse($rows), 0, $lines);
}

// ---------- Настройки ----------

/**
 * Настройки дополнительно кэшируются в PHP-файл (cache/settings.php).
 * Благодаря этому страницы из файлового кэша отдаются без единого запроса к БД.
 */
function settings_cache_file(): string {
	return ROOT . '/cache/settings.php';
}

/** Атомарно записать кэш настроек (если папка cache доступна на запись) */
function settings_cache_write(array $data): void {
	$f = settings_cache_file();
	$dir = dirname($f);
	if (!is_dir($dir) || !is_writable($dir)) return;
	$php = "<?php\n// Кэш настроек OpenCat — генерируется автоматически, не редактировать вручную\nreturn " . var_export($data, true) . ";\n";
	$tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
	if (@file_put_contents($tmp, $php, LOCK_EX) !== false) {
		if (!@rename($tmp, $f)) @unlink($tmp);
	}
}

function load_settings(): void {
	global $S;
	$f = settings_cache_file();
	if (is_file($f)) {
		$data = @include $f;
		if (is_array($data)) { $S = $data; return; }
	}
	$S = [];
	$ok = true;
	try {
		foreach (q("SELECT skey, svalue FROM settings") as $r) $S[$r['skey']] = $r['svalue'];
	} catch (Throwable $e) { $S = []; $ok = false; }
	if ($ok) settings_cache_write($S);
}

function setting(string $k, string $d = ''): string {
	global $S;
	return (isset($S[$k]) && $S[$k] !== '') ? $S[$k] : $d;
}

function setting_save(string $k, string $v): void {
	global $S;
	$S[$k] = $v;
	q("DELETE FROM settings WHERE skey=?", [$k]);
	q("INSERT INTO settings (skey, svalue) VALUES (?,?)", [$k, $v]);
	settings_cache_write($S);
}

// ---------- URL ----------

/** Префикс каталога установки (для фронта), например '' или '/shop' */
function base(): string {
	static $b = null;
	if ($b === null) {
		$sn = $_SERVER['SCRIPT_NAME'] ?? '/';
		$b = rtrim(str_replace('\\', '/', dirname($sn)), '/');
		if ($b === '.') $b = '';
	}
	return $b;
}

/** Корень сайта относительно домена (безопасно и для админки, и для подкаталога) */
function root_base(): string {
	static $r = null;
	if ($r === null) {
		$sn = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
		$dir = rtrim(str_replace('\\', '/', dirname($sn)), '/');
		if ($dir === '.') $dir = '';
		// скрипт админки лежит в ROOT/admin — поднимаемся на уровень выше.
		// Проверяем по файловой системе, чтобы сайт, установленный в папку «admin», не пострадал.
		if (basename($dir) === 'admin' && is_file(ROOT . '/admin/' . basename($sn))) {
			$dir = rtrim(str_replace('\\', '/', dirname($dir)), '/');
			if ($dir === '.') $dir = '';
		}
		$r = $dir;
	}
	return $r;
}

/** Внутренняя ссылка: url('/catalog') */
function url(string $p = '/'): string {
	return base() . ($p[0] === '/' ? $p : '/' . $p);
}

/** Абсолютный адрес сайта из настроек (с автодетектом) */
function site_url(): string {
	$s = rtrim(setting('site_url'), '/');
	if ($s !== '') return $s;
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
	$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
	return ($https ? 'https://' : 'http://') . $host . root_base();
}

function canonical_url(string $p): string {
	return site_url() . ($p[0] === '/' ? $p : '/' . $p);
}

/** Текущий путь запроса без базового префикса, без слеша на конце */
function current_path(): string {
	$p = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
	$b = base();
	if ($b && strpos($p, $b) === 0) $p = substr($p, strlen($b));
	$p = rtrim($p, '/');
	return $p === '' ? '/' : $p;
}

/**
 * 301-нормализация URL (только GET/HEAD):
 *  - убирает хвостовой слеш (/catalog/x/ → /catalog/x);
 *  - приводит путь к нижнему регистру;
 *  - выкидывает ?page=1 (чтобы страница не дублировалась).
 * Это устраняет дубли для поисковиков.
 */
function normalize_request(): void {
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	if ($method !== 'GET' && $method !== 'HEAD') return;
	$parts = parse_url($_SERVER['REQUEST_URI'] ?? '/');
	$path = $parts['path'] ?? '/';
	$qs = $parts['query'] ?? '';

	$b = base();
	$rest = $path;
	if ($b !== '' && strpos($path, $b) === 0) $rest = substr($path, strlen($b));

	$newRest = $rest;
	if ($newRest !== '' && $newRest !== '/' && substr($newRest, -1) === '/') $newRest = rtrim($newRest, '/');
	$newRest = mb_strtolower($newRest, 'UTF-8');

	$newQs = $qs;
	if ($qs !== '') {
		parse_str($qs, $pp);
		if (isset($pp['page']) && (string)$pp['page'] === '1') {
			unset($pp['page']);
			$newQs = http_build_query($pp);
		}
	}

	$newPath = $b . $newRest;
	if ($newPath === '') $newPath = '/';
	if ($newPath !== $path || $newQs !== $qs) {
		header('Location: ' . $newPath . ($newQs !== '' ? '?' . $newQs : ''), true, 301);
		exit;
	}
}

// ---------- Slug / ЧПУ ----------

function translit(string $s): string {
	$map = [
		'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y',
		'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
		'х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
		'і'=>'i','ї'=>'i','є'=>'e','ґ'=>'g','ў'=>'u',
	];
	$s = mb_strtolower(trim($s), 'UTF-8');
	$s = strtr($s, $map);
	$s = preg_replace('/[^a-z0-9]+/', '-', $s);
	$s = preg_replace('/-{2,}/', '-', $s);
	return trim($s, '-') ?: 'item';
}

function slugify(string $s): string {
	return translit($s);
}

/** Уникальный slug в таблице (при совпадении добавляет -2, -3, ...) */
function slug_unique(string $table, string $slug, int $excludeId = 0): string {
	$base = $slug;
	$i = 1;
	while (true) {
		$c = (int)qv("SELECT COUNT(*) FROM {$table} WHERE slug=? AND id<>?", [$slug, $excludeId]);
		if ($c === 0) return $slug;
		$i++;
		$slug = $base . '-' . $i;
		if ($i > 100) return $base . '-' . substr(md5(uniqid('', true)), 0, 6);
	}
}

// ---------- CSRF и флеш-сообщения ----------
//
// Токен не зависит от сессии: он подписан секретом сайта (HMAC) и содержит
// время выдачи. Так вход в админку работает даже там, где PHP не сохраняет
// сессию (нет прав на session.save_path, агрессивное кэширование и т. п.).
// Дополнительно токен всё равно сверяется с сессией, если она есть.

/** Секрет сайта для подписи токенов (файл в cache, иначе настройка в БД) */
function csrf_secret(): string {
	static $s = null;
	if ($s !== null) return $s;

	$f = ROOT . '/cache/csrf.key';
	if (is_file($f)) {
		$k = trim((string)@file_get_contents($f));
		if (strlen($k) >= 32) return $s = $k;
	}

	$k = trim(setting('csrf_secret'));
	if (strlen($k) >= 32) {
		@file_put_contents($f, $k, LOCK_EX);
		return $s = $k;
	}

	$k = bin2hex(random_bytes(32));
	try { setting_save('csrf_secret', $k); } catch (Throwable $e) { /* БД недоступна */ }
	@file_put_contents($f, $k, LOCK_EX);
	return $s = $k;
}

/** Подписать метку времени: «время.подпись» в base64url */
function csrf_sign(int $ts): string {
	$sig = hash_hmac('sha256', (string)$ts, csrf_secret());
	return rtrim(strtr(base64_encode($ts . '.' . $sig), '+/', '-_'), '=');
}

/** Проверить подписанный токен: подпись верна и не старше суток */
function csrf_verify(string $t): bool {
	if ($t === '' || strlen($t) > 200) return false;
	$raw = base64_decode(strtr($t, '-_', '+/'), true);
	if ($raw === false || strpos($raw, '.') === false) return false;
	[$ts, $sig] = explode('.', $raw, 2);
	if (!ctype_digit($ts)) return false;
	$want = hash_hmac('sha256', $ts, csrf_secret());
	if (!hash_equals($want, $sig)) return false;
	// срок жизни токена: сутки (форма может быть открыта долго)
	return (int)$ts > time() - 86400 && (int)$ts < time() + 300;
}

function csrf_token(): string {
	$t = csrf_sign(time());
	// сессионную копию держим для совместимости и быстрой проверки
	$_SESSION['csrf'] = $t;
	return $t;
}

function csrf_valid(string $t): bool {
	if ($t === '') return false;

	// 1. подпись — работает без сессии
	if (csrf_verify($t)) return true;

	// 2. совпадение с сессией (текущий или предыдущий токен)
	$cur = (string)($_SESSION['csrf'] ?? '');
	if ($cur !== '' && hash_equals($cur, $t)) return true;
	$prev = (string)($_SESSION['csrf_prev'] ?? '');
	return $prev !== '' && hash_equals($prev, $t);
}

/** Запомнить текущий токен как «предыдущий» — вызывать перед сменой сессии */
function csrf_rotate(): void {
	if (!empty($_SESSION['csrf'])) $_SESSION['csrf_prev'] = $_SESSION['csrf'];
	unset($_SESSION['csrf']);
}

function check_csrf(): void {
	if (csrf_valid($_POST['csrf'] ?? '')) return;

	// понятная причина вместо голого текста: чаще всего это устаревшая форма
	// из кэша браузера или отсутствующая сессия (cookie не сохранились)
	$hasSession = !empty($_SESSION['csrf']);
	$hasToken = trim((string)($_POST['csrf'] ?? '')) !== '';
	$reason = !$hasSession
		? 'сессия не сохранилась (браузер не принял cookie или истекла)'
		: (!$hasToken ? 'форма отправлена без токена' : 'токен в форме устарел');
	if (function_exists('mail_log')) {
		// не отдельный журнал: пишем в общий лог ошибок, чтобы было видно в админке
		@file_put_contents(ROOT . '/cache/csrf.log',
			date('Y-m-d H:i:s') . ' ' . ($_SERVER['REQUEST_URI'] ?? '?') . ' — ' . $reason
			. ' | session=' . ($hasSession ? 'есть' : 'нет') . ' | token=' . ($hasToken ? 'есть' : 'нет') . "\n",
			FILE_APPEND | LOCK_EX);
	}

	http_response_code(400);
	header('Content-Type: text/html; charset=utf-8');
	header('Cache-Control: no-store');
	echo '<!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>Форма устарела</title>'
		. '<style>body{font-family:system-ui,Arial,sans-serif;background:#f8fafc;padding:40px;color:#1e293b}'
		. '.box{max-width:560px;margin:0 auto;background:#fff;border:1px solid #fde68a;border-radius:12px;padding:26px}'
		. 'h1{font-size:19px;margin:0 0 10px;color:#92400e}p{font-size:14px;line-height:1.55;margin:0 0 12px}'
		. 'a.btn{display:inline-block;background:#1d4ed8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none}'
		. '.muted{color:#64748b;font-size:12px}</style></head><body><div class="box">'
		. '<h1>Форма устарела</h1>'
		. '<p>Страница была открыта слишком давно или сохранена в кэше браузера. Обновите её и повторите действие.</p>'
		. '<p><a class="btn" href="' . htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/', ENT_QUOTES, 'UTF-8') . '">Обновить страницу</a></p>'
		. '<p class="muted">Причина: ' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '. '
		. 'Если повторяется — проверьте, что браузер принимает cookie сайта, и войдите заново.</p>'
		. '</div></body></html>';
	exit;
}

/**
 * Публичный CSRF-токен (один на сайт, хранится в настройках).
 * Нужен, потому что страницы кэшируются и токен из сессии в кэше не сработал бы.
 * Защищает от отправки форм с чужих сайтов (CSRF), но не от XSS.
 */
function public_csrf_token(): string {
	$t = setting('csrf_public');
	if ($t === '') {
		$t = bin2hex(random_bytes(16));
		setting_save('csrf_public', $t);
	}
	return $t;
}

function check_public_csrf(): void {
	if (!hash_equals(public_csrf_token(), $_POST['csrf'] ?? '')) {
		http_response_code(400);
		exit('Недействительный CSRF-токен. Вернитесь назад и обновите страницу.');
	}
}

function flash(string $msg, string $type = 'ok'): void {
	$_SESSION['flash'][] = ['m' => $msg, 't' => $type];
}

function get_flashes(): array {
	$f = $_SESSION['flash'] ?? [];
	unset($_SESSION['flash']);
	return $f;
}

// ---------- Каталог (дерево разделов) ----------

/**
 * Дерево разделов: ['byId' => [id => row+children], 'root' => [id...]]
 * $all = true — включая неактивные (для админки)
 */
function categories_tree(bool $all = false): array {
	static $cache = [];
	$key = $all ? 'all' : 'active';
	if (isset($cache[$key])) return $cache[$key];
	$rows = $all
		? q("SELECT * FROM categories ORDER BY sort, title")
		: q("SELECT * FROM categories WHERE is_active=1 ORDER BY sort, title");
	$byId = [];
	foreach ($rows as $r) { $r['children'] = []; $byId[(int)$r['id']] = $r; }
	$root = [];
	foreach ($byId as $id => $r) {
		$p = (int)$r['parent_id'];
		if ($p && isset($byId[$p])) $byId[$p]['children'][] = $id;
		else $root[] = $id;
	}
	return $cache[$key] = ['byId' => $byId, 'root' => $root];
}

function cat_by(int $id, bool $all = false): ?array {
	$t = categories_tree($all);
	return $t['byId'][$id] ?? null;
}

/** Цепочка от корня до раздела */
function cat_chain(int $id, bool $all = false): array {
	$t = categories_tree($all);
	$chain = [];
	while ($id && isset($t['byId'][$id])) {
		array_unshift($chain, $t['byId'][$id]);
		$id = (int)$t['byId'][$id]['parent_id'];
	}
	return $chain;
}

/** Сам раздел и все вложенные (для выборки товаров) */
function cat_descendants(int $id, bool $all = false): array {
	$t = categories_tree($all);
	$out = [];
	$stack = [$id];
	while ($stack) {
		$cur = array_pop($stack);
		if (!isset($t['byId'][$cur])) continue;
		$out[] = $cur;
		foreach (array_reverse($t['byId'][$cur]['children']) as $c) $stack[] = $c;
	}
	return $out;
}

function cat_url(array $cat, bool $all = false): string {
	$slugs = [];
	foreach (cat_chain((int)$cat['id'], $all) as $c) $slugs[] = $c['slug'];
	return '/catalog/' . implode('/', $slugs);
}

/**
 * Пункты хлебных крошек для раздела: все родители (ссылками) + сам раздел (без ссылки).
 * Возвращает массив для breadcrumbs().
 */
function cat_crumbs(array $cat, bool $all = false): array {
	$items = [];
	$chain = cat_chain((int)$cat['id'], $all);
	$last = count($chain) - 1;
	foreach ($chain as $i => $c) {
		$items[] = $i === $last
			? ['title' => $c['title']]
			: ['title' => $c['title'], 'url' => cat_url($c, $all)];
	}
	return $items;
}

function product_url(array $p, bool $all = false): string {
	$cid = (int)($p['category_id'] ?? 0);
	$cat = $cid ? cat_by($cid, $all) : null;
	return $cat ? cat_url($cat, $all) . '/' . $p['slug'] : '/catalog/' . $p['slug'];
}

/** Пункты главного меню: разделы верхнего уровня + отмеченные страницы */
function menu_items(): array {
	$items = [];
	foreach (categories_tree()['root'] as $id) {
		$c = cat_by($id);
		$items[] = ['url' => cat_url($c), 'title' => $c['title']];
	}
	foreach (q("SELECT title, slug FROM pages WHERE is_active=1 AND in_menu=1 ORDER BY sort, id") as $pg) {
		$items[] = ['url' => '/' . $pg['slug'], 'title' => $pg['title']];
	}
	return $items;
}

/**
 * Только разделы каталога (верхний уровень) — для выпадающего «Каталог».
 * Страницы сайта сюда не попадают: они выводятся отдельными пунктами меню.
 */
function catalog_menu_items(): array {
	$items = [];
	foreach (categories_tree()['root'] as $id) {
		$c = cat_by($id);
		if (!$c) continue;
		$items[] = ['url' => cat_url($c), 'title' => $c['title']];
	}
	return $items;
}

// ---------- Ограничение частоты (антиспам / антиперебор) ----------

function client_ip(): string {
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	return is_string($ip) ? $ip : '';
}

/**
 * Состояние скользящего окна rate-limit для ключа.
 * $add = true — учесть текущую попытку. Хранится в data/rl (папка закрыта от веба).
 * Если писать некуда — fail open (не блокируем сайт).
 */
function rate_state(string $key, int $window, bool $add = false): int {
	$dir = ROOT . '/data/rl';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	if (!is_dir($dir) || !is_writable($dir)) return 0;
	$f = $dir . '/' . sha1($key) . '.json';
	$now = time();
	$ts = [];
	if (is_file($f)) {
		$a = json_decode((string)@file_get_contents($f), true);
		if (is_array($a)) $ts = $a;
	}
	$ts = array_values(array_filter($ts, fn($t) => is_numeric($t) && (int)$t > $now - $window));
	if ($add) {
		$ts[] = $now;
		@file_put_contents($f, json_encode($ts), LOCK_EX);
		if (mt_rand(1, 50) === 1) { // редкая уборка старых файлов
			foreach (glob($dir . '/*.json') ?: [] as $old) {
				if (@filemtime($old) < $now - 86400) @unlink($old);
			}
		}
	}
	return count($ts);
}

/** true — запрос разрешён (и учитывается), false — лимит превышен */
function rate_limit(string $key, int $limit, int $window): bool {
	return rate_state($key, $window, true) <= $limit;
}

/** Сбросить счётчик (например, после успешного входа) */
function rate_reset(string $key): void {
	@unlink(ROOT . '/data/rl/' . sha1($key) . '.json');
}

// ---------- Порядок вывода ----------

/**
 * Переставить элемент в списке. $pos — позиция с 1 (1 — первый).
 * Если позиция занята, элемент встаёт на неё, а остальные сдвигаются.
 */
function sort_place(array $ids, int $id, int $pos): array {
	$ids = array_values(array_filter($ids, function ($x) use ($id) { return (int)$x !== $id; }));
	$pos = max(1, min($pos, count($ids) + 1));
	array_splice($ids, $pos - 1, 0, [$id]);
	return $ids;
}

/** Поставить $id перед/после $target в списке */
function sort_move_to(array $ids, int $id, int $target, bool $after): array {
	if ($id === $target) return array_values(array_map('intval', $ids));
	$ids = array_values(array_filter($ids, function ($x) use ($id) { return (int)$x !== $id; }));
	$ti = array_search($target, array_map('intval', $ids), true);
	if ($ti === false) return $ids;
	array_splice($ids, (int)$ti + ($after ? 1 : 0), 0, [$id]);
	return $ids;
}

/** Записать последовательные sort = 1..N для элементов области */
function sort_apply(string $table, array $ids): void {
	if (!in_array($table, ['categories', 'products'], true)) return;
	$i = 0;
	foreach ($ids as $id) {
		$i++;
		q("UPDATE {$table} SET sort=? WHERE id=?", [$i, (int)$id]);
	}
}

/** Упорядоченные id разделов внутри родителя */
function categories_ordered(int $parentId): array {
	$out = [];
	foreach (q("SELECT id FROM categories WHERE parent_id=? ORDER BY sort, id", [$parentId]) as $r) $out[] = (int)$r['id'];
	return $out;
}

/** Упорядоченные id товаров внутри раздела */
function products_ordered(int $catId): array {
	$out = [];
	foreach (q("SELECT id FROM products WHERE category_id=? ORDER BY sort, id", [$catId]) as $r) $out[] = (int)$r['id'];
	return $out;
}

/** Поставить раздел на позицию $pos внутри родителя (1 — первый) */
function categories_place(int $id, int $parentId, int $pos): void {
	$ids = categories_ordered($parentId);
	if (!in_array($id, $ids, true)) $ids[] = $id;
	sort_apply('categories', sort_place($ids, $id, $pos));
}

/** Поставить товар на позицию $pos внутри раздела (1 — первый) */
function products_place(int $id, int $catId, int $pos): void {
	$ids = products_ordered($catId);
	if (!in_array($id, $ids, true)) $ids[] = $id;
	sort_apply('products', sort_place($ids, $id, $pos));
}

/** Перенумеровать область 1..N без перемещений (после ухода элемента) */
function categories_resequence(int $parentId): void {
	sort_apply('categories', categories_ordered($parentId));
}

function products_resequence(int $catId): void {
	sort_apply('products', products_ordered($catId));
}

// ---------- Форматирование ----------

function money($n): string {
	$n = (float)$n;
	$d = ($n == (int)$n) ? 0 : 2;
	return number_format($n, $d, '.', ' ') . ' ' . setting('currency', '₽');
}

/**
 * Цена для витрины: если цена не задана (0), возвращает пустую строку.
 * Демо-каталог идёт без цен — их указывает владелец сайта.
 */
function price_text($n): string {
	return (float)$n > 0 ? money($n) : '';
}

function currency_code(): string {
	return setting('currency_code', 'RUB');
}

/** Первая картинка из JSON-поля images */
function json_first(?string $json): string {
	$a = json_decode((string)$json, true);
	return (is_array($a) && $a) ? (string)reset($a) : '';
}

/** Чистый текст из HTML, обрезанный до $len символов */
function excerpt(?string $html, int $len = 160): string {
	$t = trim(preg_replace('/\s+/u', ' ', strip_tags((string)$html)));
	if ($t === '') return '';
	if (mb_strlen($t, 'UTF-8') > $len) {
		$t = rtrim(mb_substr($t, 0, $len, 'UTF-8'), " \t,.;:-!…") . '…';
	}
	return $t;
}

/** Заголовок страницы: SEO-вариант или шаблон «{title} — {site}» */
function title_of(?string $leaf, ?string $seoTitle = null): string {
	$leaf = (string)$leaf;
	$seoTitle = (string)$seoTitle;
	if ($seoTitle !== '') return $seoTitle;
	return str_replace(['{title}', '{site}'], [$leaf, setting('site_name')], setting('meta_title_tpl', '{title} — {site}'));
}

// ---------- Хлебные крошки ----------

/** $items = [['title'=>..., 'url'=>'/catalog/...'], ..., ['title'=>'Текущая']] */
function breadcrumbs(array $items): string {
	$out = '<nav class="breadcrumbs" aria-label="Хлебные крошки"><a href="' . e(url('/')) . '">Главная</a>';
	$json = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Главная', 'item' => canonical_url('/')]];
	$i = 1;
	foreach ($items as $it) {
		$i++;
		$last = empty($it['url']);
		$out .= ' <span class="crumb-sep">/</span> ';
		$out .= $last
			? '<span class="crumb-cur">' . e($it['title']) . '</span>'
			: '<a href="' . e(url($it['url'])) . '">' . e($it['title']) . '</a>';
		$j = ['@type' => 'ListItem', 'position' => $i, 'name' => $it['title']];
		if (!$last) $j['item'] = canonical_url($it['url']);
		$json[] = $j;
	}
	$out .= '</nav>';
	ctx_jsonld(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $json]);
	return $out;
}

// ---------- Пагинация ----------

function paginate(int $total, int $page, int $perPage, string $path, array $params = []): string {
	if ($total <= $perPage) return '';
	$pages = (int)ceil($total / $perPage);
	$page = max(1, min($page, $pages));
	$html = '<nav class="pagination" aria-label="Страницы">';
	for ($i = 1; $i <= $pages; $i++) {
		if ($pages > 12 && $i > 3 && $i < $pages - 2 && abs($i - $page) > 2) {
			if ($i === 4) $html .= '<span class="pg-dots">…</span>';
			continue;
		}
		$p = $params;
		$p['page'] = $i;
		if ($i === 1) unset($p['page']); // стр.1 — это чистый URL без ?page=1
		$qs = http_build_query($p);
		if ($i === $page) $html .= '<span class="pg-cur" aria-current="page">' . $i . '</span>';
		else $html .= '<a href="' . e(url($path) . ($qs ? '?' . $qs : '')) . '">' . $i . '</a>';
	}
	return $html . '</nav>';
}

// ---------- Очистка HTML (для WYSIWYG-контента) ----------

function sanitize_html(string $html): string {
	// целиком вырезаем script/style вместе с содержимым
	$html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
	// неразрешённые теги убираем вместе с содержимым (svg/math/object/embed/iframe/form могут нести скрипты)
	$html = preg_replace('#<\s*(svg|math|object|embed|iframe|form|noscript|template|link|meta|base)\b[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
	$allowed = ['p','br','b','strong','i','em','u','s','ul','ol','li','a','img','h1','h2','h3','h4',
		'blockquote','table','thead','tbody','tr','td','th','figure','figcaption','span','div','code','pre','hr','sub','sup','small','mark'];
	$allowedAttr = [
		'a' => ['href', 'title', 'target', 'rel'],
		'img' => ['src', 'alt', 'width', 'height', 'loading'],
		'td' => ['colspan', 'rowspan'], 'th' => ['colspan', 'rowspan'],
	];
	$globalAttr = ['class'];

	// разбираем каждый тег, собираем заново только из разрешённых атрибутов —
	// это закрывает весь класс обходов через кавычки и «недозакрытые» значения
	$html = preg_replace_callback('#<\s*/?\s*([a-z][a-z0-9]*)\b([^>]*)>#i', function ($m) use ($allowed, $allowedAttr, $globalAttr) {
		$tag = strtolower($m[1]);
		if (!in_array($tag, $allowed, true)) return '';
		$closing = ltrim($m[0], '<') !== $m[0] && preg_match('#^<\s*/#', $m[0]) === 1;
		if ($closing) return '</' . $tag . '>';

		// атрибуты: name="v" | name='v' | name=v ; незакрытая кавычка = значение до конца тега
		preg_match_all('#([a-z][a-z0-9\-:]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|"([^>]*)|\'([^>]*)|([^\s"\'>]*))#i', $m[2], $am, PREG_SET_ORDER);
		$attrs = [];
		foreach ($am as $a) {
			$name = strtolower($a[1]);
			if (!in_array($name, $globalAttr, true) && !in_array($name, $allowedAttr[$tag] ?? [], true)) continue;
			$val = $a[2] ?? '';
			if ($val === '' && isset($a[3]) && $a[3] !== '') $val = $a[3];
			if ($val === '' && isset($a[4]) && $a[4] !== '') $val = $a[4];
			if ($val === '' && isset($a[5]) && $a[5] !== '') $val = $a[5];
			if ($val === '' && isset($a[6]) && $a[6] !== '') $val = $a[6];
			// нормализуем: сущности, управляющие символы, регистр
			$norm = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
			if (in_array($name, ['href', 'src'], true)) {
				// разрешены: абсолютные http(s), пути от корня, относительные без схемы, якоря, mailto/tel
				$ok = $norm === ''
					|| preg_match('~^(https?:|/|#|mailto:|tel:)~', $norm)
					|| (preg_match('~^[a-z0-9][a-z0-9._/\-]*~', $norm) && !preg_match('~^[a-z][a-z0-9+.\-]*:~', $norm));
				// data: — только растровые картинки в base64; SVG в любом виде исполняет скрипты
				if ($name === 'src' && preg_match('~^data:image/(png|jpe?g|gif|webp);base64,[a-z0-9+/=]*$~i', $norm)) $ok = true;
				// в значении не должно быть < > " ' и слов-обработчиков — это всегда попытка обхода
				if (preg_match('~[<>"\']|\son\w+\s*=~i', $val)) $ok = false;
				if (!$ok) continue;
			}
			if ($name === 'target' && !in_array($norm, ['_blank', '_self'], true)) continue;
			if ($name === 'target' && $norm === '_blank') $attrs['rel'] = 'noopener';
			$attrs[$name] = $val;
		}
		$out = '<' . $tag;
		foreach ($attrs as $n => $v) $out .= ' ' . $n . '="' . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '"';
		return $out . '>';
	}, $html);
	// незакрытые/лишние кавычки, оставшиеся вне тегов, больше не опасны: теги уже собраны заново
	return $html;
}
