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

// ---------- Настройки ----------

function load_settings(): void {
	global $S;
	$S = [];
	try {
		foreach (q("SELECT skey, svalue FROM settings") as $r) $S[$r['skey']] = $r['svalue'];
	} catch (Throwable $e) { $S = []; }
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

/** Корень сайта относительно домена (безопасно и для админки) */
function root_base(): string {
	static $r = null;
	if ($r === null) {
		$sn = $_SERVER['SCRIPT_NAME'] ?? '/';
		$d = str_replace('\\', '/', dirname(dirname($sn)));
		$r = rtrim($d, '/');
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

function csrf_token(): string {
	if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
	return $_SESSION['csrf'];
}

function csrf_valid(string $t): bool {
	return $t !== '' && hash_equals($_SESSION['csrf'] ?? '', $t);
}

function check_csrf(): void {
	if (!csrf_valid($_POST['csrf'] ?? '')) {
		http_response_code(400);
		exit('Недействительный CSRF-токен. Вернитесь назад и обновите страницу.');
	}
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

// ---------- Форматирование ----------

function money($n): string {
	$n = (float)$n;
	$d = ($n == (int)$n) ? 0 : 2;
	return number_format($n, $d, '.', ' ') . ' ' . setting('currency', '₽');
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
		$params['page'] = $i;
		$qs = http_build_query($params);
		if ($i === $page) $html .= '<span class="pg-cur" aria-current="page">' . $i . '</span>';
		else $html .= '<a href="' . e(url($path) . ($qs ? '?' . $qs : '')) . '">' . $i . '</a>';
	}
	return $html . '</nav>';
}

// ---------- Очистка HTML (для WYSIWYG-контента) ----------

function sanitize_html(string $html): string {
	// целиком вырезаем script/style
	$html = preg_replace('#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html);
	$allowed = '<p><br><b><strong><i><em><u><s><ul><ol><li><a><img><h1><h2><h3><h4>'
		. '<blockquote><table><thead><tbody><tr><td><th><figure><figcaption><span><div><code><pre><hr><sub><sup><small><mark>';
	$html = strip_tags($html, $allowed);
	// обработчики событий
	$html = preg_replace('/\son\w+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
	// javascript:/vbscript: в href/src
	$html = preg_replace('/\s(href|src)\s*=\s*(["\'])\s*(javascript|vbscript)\s*:[^"\']*\2/i', ' $1=""', $html);
	return $html;
}
