<?php
// OpenCat — API для управления контентом извне (в том числе ИИ-агентами).
//
// Аутентификация: заголовок Authorization: Bearer <токен> (или X-API-Key).
// Токены создаются в админке («API») и хранятся в таблице api_tokens.
// Каждый токен имеет права (scopes): read, write, media, settings, admin.
//
// Формат ответа — JSON. Ошибки: {"ok":false,"error":"…"} с HTTP-кодом.

/** Отдать JSON и завершить запрос */
function api_out($data, int $code = 200): void {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
	exit;
}

function api_ok($data = []): void {
	api_out(['ok' => true] + (is_array($data) ? $data : ['result' => $data]));
}

function api_fail(string $msg, int $code = 400): void {
	api_out(['ok' => false, 'error' => $msg], $code);
}

/** Тело запроса: JSON или form-data */
function api_body(): array {
	static $body = null;
	if ($body !== null) return $body;

	$raw = (string)@file_get_contents('php://input');
	$type = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));

	if ($raw !== '' && (strpos($type, 'json') !== false || $raw[0] === '{' || $raw[0] === '[')) {
		$j = json_decode($raw, true);
		$body = is_array($j) ? $j : [];
	} else {
		$body = $_POST;
	}
	return $body;
}

/** Права токена */
function api_scopes(): array {
	$t = $GLOBALS['API_TOKEN'] ?? null;
	if (!$t) return [];
	$s = json_decode((string)($t['scopes'] ?? ''), true);
	if (!is_array($s) || !$s) return [];
	return array_map('strval', $s);
}

function api_can(string $scope): bool {
	$s = api_scopes();
	return in_array('*', $s, true) || in_array($scope, $s, true);
}

function api_need(string $scope): void {
	if (!api_can($scope)) api_fail('Токену не разрешено: ' . $scope, 403);
}

/** Проверка токена. Возвращает строку токена или завершает запрос. */
function api_auth(): array {
	$h = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
	if ($h === '' && !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) $h = (string)$_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
	$key = '';
	if (preg_match('/^Bearer\s+(.+)$/i', trim($h), $m)) $key = trim($m[1]);
	if ($key === '') $key = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
	if ($key === '') api_fail('Нужен токен: Authorization: Bearer <токен>', 401);

	$hash = hash('sha256', $key);
	$row = q1("SELECT * FROM api_tokens WHERE token_hash=? AND is_active=1", [$hash]);
	if (!$row) api_fail('Неверный или отозванный токен', 401);

	// лимит запросов на токен: 600 в минуту
	if (!rate_limit('api:' . (int)$row['id'], 600, 60)) {
		api_fail('Слишком много запросов, попробуйте позже', 429);
	}

	q("UPDATE api_tokens SET last_used_at=? WHERE id=?", [now(), (int)$row['id']]);
	$GLOBALS['API_TOKEN'] = $row;
	return $row;
}

/** Публичный адрес картинки из uploads */
function api_media_url(string $name): string {
	return site_url() . '/uploads/' . $name;
}

/** Нормализовать товар для ответа */
function api_product_out(array $p, bool $full = true): array {
	$imgs = json_decode((string)($p['images'] ?? ''), true) ?: [];
	$out = [
		'id' => (int)$p['id'],
		'title' => (string)$p['title'],
		'slug' => (string)$p['slug'],
		'sku' => (string)($p['sku'] ?? ''),
		'price' => (float)$p['price'],
		'category_id' => (int)$p['category_id'],
		'is_active' => (int)$p['is_active'],
		'is_hit' => (int)($p['is_hit'] ?? 0),
		'is_new' => (int)($p['is_new'] ?? 0),
		'is_featured' => (int)($p['is_featured'] ?? 0),
		'sort' => (int)($p['sort'] ?? 0),
		'images' => $imgs,
		'image_urls' => array_map(function ($f) {
			return strpos($f, 'assets/') === 0 ? site_url() . '/' . $f : api_media_url($f);
		}, $imgs),
		'short_description' => (string)($p['short_description'] ?? ''),
	];
	if ($full) {
		$out['description'] = (string)($p['description'] ?? '');
		$out['seo_title'] = (string)($p['seo_title'] ?? '');
		$out['seo_description'] = (string)($p['seo_description'] ?? '');
		$out['url'] = site_url() . product_url($p);
		// характеристики: params — по коду (как в документации), params_by_id — по id
		$vals = param_values((int)$p['id']);
		$byCode = [];
		foreach ($vals as $pid => $v) {
			$pp = q1("SELECT code FROM params WHERE id=?", [$pid]);
			$code = $pp && (string)$pp['code'] !== '' ? (string)$pp['code'] : 'p' . $pid;
			$byCode[$code] = $v;
		}
		$out['params'] = $byCode;
		$out['params_by_id'] = $vals;
	}
	return $out;
}

/** Нормализовать раздел */
function api_category_out(array $c, bool $full = true): array {
	$out = [
		'id' => (int)$c['id'],
		'parent_id' => (int)$c['parent_id'],
		'title' => (string)$c['title'],
		'slug' => (string)$c['slug'],
		'is_active' => (int)$c['is_active'],
		'sort' => (int)($c['sort'] ?? 0),
		'image' => (string)($c['image'] ?? ''),
		'url' => site_url() . cat_url($c, true),
	];
	if ($full) {
		$out['description'] = (string)($c['description'] ?? '');
		$out['seo_title'] = (string)($c['seo_title'] ?? '');
		$out['seo_description'] = (string)($c['seo_description'] ?? '');
	}
	return $out;
}

/** Список доступных методов — чтобы агент мог сориентироваться */
function api_index(): array {
	return [
		'name' => 'OpenCat API',
		'version' => function_exists('app_version') ? app_version() : '',
		'auth' => 'Authorization: Bearer <токен> (токен создаётся в админке → «API»)',
		'scopes' => [
			'read' => 'чтение каталога, страниц, новостей',
			'write' => 'создание, изменение и удаление контента',
			'media' => 'загрузка и удаление изображений',
			'settings' => 'чтение и изменение настроек сайта',
			'admin' => 'полный доступ, включая заказы и сообщения',
			'*' => 'всё сразу',
		],
		'endpoints' => [
			'GET    /api' => 'этот список',
			'GET    /api/ping' => 'проверка связи',
			'GET    /api/categories' => 'дерево разделов (или ?flat=1 — списком)',
			'POST   /api/categories' => 'создать раздел',
			'GET    /api/categories/{id}' => 'раздел',
			'PATCH  /api/categories/{id}' => 'изменить раздел',
			'DELETE /api/categories/{id}' => 'удалить раздел (только пустой)',
			'GET    /api/products' => 'товары: ?category_id=&q=&page=&per=',
			'POST   /api/products' => 'создать товар',
			'GET    /api/products/{id}' => 'товар с характеристиками',
			'PATCH  /api/products/{id}' => 'изменить товар (в т.ч. params: код => значение)',
			'DELETE /api/products/{id}' => 'удалить товар',
			'GET    /api/params' => 'характеристики: ?category_id=',
			'POST   /api/params' => 'создать характеристику (category_id, name, code, type)',
			'GET    /api/params/{id}' => 'характеристика',
			'PATCH  /api/params/{id}' => 'изменить характеристику',
			'DELETE /api/params/{id}' => 'удалить характеристику вместе со значениями',
			'GET    /api/pages' => 'страницы сайта',
			'POST   /api/pages' => 'создать страницу',
			'PATCH  /api/pages/{id}' => 'изменить страницу',
			'DELETE /api/pages/{id}' => 'удалить страницу',
			'GET    /api/news' => 'новости',
			'POST   /api/news' => 'создать новость',
			'PATCH  /api/news/{id}' => 'изменить новость',
			'DELETE /api/news/{id}' => 'удалить новость',
			'GET    /api/settings' => 'настройки сайта',
			'PATCH  /api/settings' => 'изменить настройки',
			'GET    /api/media' => 'список загруженных изображений',
			'POST   /api/media' => 'загрузить изображение (multipart «file» или JSON image_base64)',
			'DELETE /api/media?name=…' => 'удалить изображение',
			'GET    /api/orders' => 'заказы (scope admin)',
			'GET    /api/messages' => 'сообщения (scope admin)',
		],
		'notes' => [
			'Тело запросов: JSON (Content-Type: application/json) или form-data.',
			'Ответы: {"ok":true,...} или {"ok":false,"error":"..."} с HTTP-кодом.',
			'Картинки товара: массив images в товаре — имена файлов из uploads или пути assets/…',
			'После изменений кэш страниц очищается автоматически.',
		],
	];
}

// ---------- Обработчики ----------

function api_products(array $segs): void {
	$id = isset($segs[0]) && ctype_digit($segs[0]) ? (int)$segs[0] : 0;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

	if ($method === 'GET' && $id === 0) {
		api_need('read');
		$q = trim((string)($_GET['q'] ?? ''));
		$cat = (int)($_GET['category_id'] ?? 0);
		$page = max(1, (int)($_GET['page'] ?? 1));
		$per = min(200, max(1, (int)($_GET['per'] ?? 50)));
		$where = ['1=1'];
		$bind = [];
		if ($cat) {
			$ids = cat_descendants($cat, true);
			$where[] = 'category_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
			$bind = array_merge($bind, $ids);
		}
		if ($q !== '') { $where[] = 'title LIKE ?'; $bind[] = '%' . $q . '%'; }
		$w = implode(' AND ', $where);
		$total = (int)qv("SELECT COUNT(*) FROM products WHERE $w", $bind);
		$off = ($page - 1) * $per;
		$rows = q("SELECT * FROM products WHERE $w ORDER BY sort, id DESC LIMIT $per OFFSET $off", $bind)->fetchAll();
		api_ok(['total' => $total, 'page' => $page, 'per' => $per,
			'items' => array_map(fn($p) => api_product_out($p, false), $rows)]);
	}

	if ($method === 'GET') {
		api_need('read');
		$p = q1("SELECT * FROM products WHERE id=?", [$id]);
		if (!$p) api_fail('Товар не найден', 404);
		api_ok(['product' => api_product_out($p)]);
	}

	if ($method === 'POST') {
		api_need('write');
		$b = api_body();
		$title = trim((string)($b['title'] ?? ''));
		if ($title === '') api_fail('Нужно поле title');
		$slug = slugify(trim((string)($b['slug'] ?? '')) ?: $title);
		$slug = slug_unique('products', $slug);
		$cid = (int)($b['category_id'] ?? 0);
		$images = $b['images'] ?? [];
		if (!is_array($images)) $images = array_filter(array_map('trim', explode(',', (string)$images)));
		$desc = sanitize_html((string)($b['description'] ?? ''));
		q("INSERT INTO products (category_id, title, slug, sku, price, short_description, description, images, seo_title, seo_description, is_active, sort, is_hit, is_new, is_featured, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
			[$cid, $title, $slug, trim((string)($b['sku'] ?? '')), (float)($b['price'] ?? 0),
			 trim((string)($b['short_description'] ?? '')), $desc,
			 json_encode(array_values($images), JSON_UNESCAPED_UNICODE),
			 trim((string)($b['seo_title'] ?? '')), trim((string)($b['seo_description'] ?? '')),
			 isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1, (int)($b['sort'] ?? 0),
			 (int)!empty($b['is_hit']), (int)!empty($b['is_new']), (int)!empty($b['is_featured']), now(), now()]);
		$pid = (int)last_id();
		// характеристики товара: params — объект «код или id» => значение
		if (array_key_exists('params', $b)) api_product_params_save($pid, $cid, $b['params']);
		cache_clear();
		$created = q1("SELECT * FROM products WHERE id=?", [$pid]);
		api_ok(['id' => $pid, 'slug' => $slug,
			'url' => $created ? site_url() . product_url($created) : null]);
	}

	if ($method === 'PATCH' || $method === 'PUT') {
		api_need('write');
		$p = q1("SELECT * FROM products WHERE id=?", [$id]);
		if (!$p) api_fail('Товар не найден', 404);
		$b = api_body();
		$fields = [];
		$bind = [];
		$map = ['category_id' => 'int', 'title' => 'str', 'sku' => 'str', 'price' => 'float',
			'short_description' => 'str', 'seo_title' => 'str', 'seo_description' => 'str',
			'is_active' => 'int', 'sort' => 'int', 'is_hit' => 'int', 'is_new' => 'int', 'is_featured' => 'int'];
		foreach ($map as $k => $type) {
			if (!array_key_exists($k, $b)) continue;
			$v = $b[$k];
			if ($type === 'int') $v = (int)(bool)$v;
			elseif ($type === 'float') $v = (float)$v;
			else $v = trim((string)$v);
			$fields[] = "$k=?";
			$bind[] = $v;
		}
		if (array_key_exists('description', $b)) {
			$fields[] = 'description=?';
			$bind[] = sanitize_html((string)$b['description']);
		}
		if (array_key_exists('images', $b)) {
			$images = $b['images'];
			if (!is_array($images)) $images = array_filter(array_map('trim', explode(',', (string)$images)));
			$fields[] = 'images=?';
			$bind[] = json_encode(array_values($images), JSON_UNESCAPED_UNICODE);
		}
		if (array_key_exists('slug', $b) && trim((string)$b['slug']) !== '') {
			$fields[] = 'slug=?';
			$bind[] = slug_unique('products', slugify((string)$b['slug']), $id);
		}
		if (array_key_exists('params', $b)) {
			api_product_params_save($id, (int)$p['category_id'], $b['params']);
		}
		if (!empty($b['params_clear'])) {
			q("DELETE FROM product_params WHERE product_id=?", [$id]);
		}
		if (!$fields && !array_key_exists('params', $b) && empty($b['params_clear'])) api_fail('Нет полей для изменения');
		if ($fields) {
			$fields[] = 'updated_at=?';
			$bind[] = now();
			$bind[] = $id;
			q("UPDATE products SET " . implode(', ', $fields) . " WHERE id=?", $bind);
		}
		cache_clear();
		api_ok(['updated' => $id]);
	}

	if ($method === 'DELETE') {
		api_need('write');
		$p = q1("SELECT * FROM products WHERE id=?", [$id]);
		if (!$p) api_fail('Товар не найден', 404);
		foreach (json_decode((string)$p['images'], true) ?: [] as $f) {
			if (strpos((string)$f, 'assets/') !== 0) img_unlink((string)$f);
		}
		q("DELETE FROM product_variants WHERE product_id=?", [$id]);
		q("DELETE FROM product_params WHERE product_id=?", [$id]);
		q("DELETE FROM products WHERE id=?", [$id]);
		cache_clear();
		api_ok(['deleted' => $id]);
	}

	api_fail('Метод не поддерживается', 405);
}

function api_categories(array $segs): void {
	$id = isset($segs[0]) && ctype_digit($segs[0]) ? (int)$segs[0] : 0;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

	if ($method === 'GET' && $id === 0) {
		api_need('read');
		$flat = !empty($_GET['flat']);
		if ($flat) {
			$rows = q("SELECT * FROM categories ORDER BY sort, id")->fetchAll();
			api_ok(['items' => array_map(fn($c) => api_category_out($c), $rows)]);
		}
		$tree = categories_tree(true);
		$build = function (array $ids) use (&$build, $tree) {
			$out = [];
			foreach ($ids as $cid) {
				if (!isset($tree['byId'][$cid])) continue;
				$c = $tree['byId'][$cid];
				$item = api_category_out($c);
				$item['children'] = $build($c['children']);
				$out[] = $item;
			}
			return $out;
		};
		api_ok(['items' => $build($tree['root'])]);
	}

	if ($method === 'GET') {
		api_need('read');
		$c = q1("SELECT * FROM categories WHERE id=?", [$id]);
		if (!$c) api_fail('Раздел не найден', 404);
		api_ok(['category' => api_category_out($c)]);
	}

	if ($method === 'POST') {
		api_need('write');
		$b = api_body();
		$title = trim((string)($b['title'] ?? ''));
		if ($title === '') api_fail('Нужно поле title');
		$slug = slugify(trim((string)($b['slug'] ?? '')) ?: $title);
		$slug = slug_unique('categories', $slug);
		q("INSERT INTO categories (parent_id, title, slug, description, seo_title, seo_description, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
			[(int)($b['parent_id'] ?? 0), $title, $slug, trim((string)($b['description'] ?? '')),
			 trim((string)($b['seo_title'] ?? '')), trim((string)($b['seo_description'] ?? '')),
			 trim((string)($b['image'] ?? '')), (int)($b['sort'] ?? 0),
			 isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1, now(), now()]);
		cache_clear();
		api_ok(['id' => (int)last_id(), 'slug' => $slug]);
	}

	if ($method === 'PATCH' || $method === 'PUT') {
		api_need('write');
		$c = q1("SELECT * FROM categories WHERE id=?", [$id]);
		if (!$c) api_fail('Раздел не найден', 404);
		$b = api_body();
		$fields = [];
		$bind = [];
		foreach (['parent_id' => 'int', 'title' => 'str', 'description' => 'str', 'seo_title' => 'str',
			'seo_description' => 'str', 'image' => 'str', 'sort' => 'int', 'is_active' => 'int'] as $k => $type) {
			if (!array_key_exists($k, $b)) continue;
			$v = $b[$k];
			$v = $type === 'int' ? (int)(bool)$v : trim((string)$v);
			$fields[] = "$k=?";
			$bind[] = $v;
		}
		if (array_key_exists('slug', $b) && trim((string)$b['slug']) !== '') {
			$fields[] = 'slug=?';
			$bind[] = slug_unique('categories', slugify((string)$b['slug']), $id);
		}
		if (!$fields) api_fail('Нет полей для изменения');
		$fields[] = 'updated_at=?';
		$bind[] = now();
		$bind[] = $id;
		q("UPDATE categories SET " . implode(', ', $fields) . " WHERE id=?", $bind);
		cache_clear();
		api_ok(['updated' => $id]);
	}

	if ($method === 'DELETE') {
		api_need('write');
		$c = q1("SELECT * FROM categories WHERE id=?", [$id]);
		if (!$c) api_fail('Раздел не найден', 404);
		$prods = (int)qv("SELECT COUNT(*) FROM products WHERE category_id=?", [$id]);
		$kids = (int)qv("SELECT COUNT(*) FROM categories WHERE parent_id=?", [$id]);
		if ($prods || $kids) api_fail('Раздел не пуст: ' . $prods . ' товаров, ' . $kids . ' подразделов', 409);
		if (($c['image'] ?? '') !== '' && strpos((string)$c['image'], 'assets/') !== 0) img_unlink((string)$c['image']);
		q("DELETE FROM product_params WHERE param_id IN (SELECT id FROM params WHERE category_id=?)", [$id]);
		q("DELETE FROM params WHERE category_id=?", [$id]);
		q("DELETE FROM categories WHERE id=?", [$id]);
		cache_clear();
		api_ok(['deleted' => $id]);
	}

	api_fail('Метод не поддерживается', 405);
}

/** Универсальный CRUD для pages и news */
function api_texts(string $table, array $segs): void {
	$id = isset($segs[0]) && ctype_digit($segs[0]) ? (int)$segs[0] : 0;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	$isPage = $table === 'pages';

	if ($method === 'GET' && $id === 0) {
		api_need('read');
		$rows = q("SELECT * FROM {$table} ORDER BY " . ($isPage ? 'sort, id' : 'published_at DESC, id DESC'))->fetchAll();
		$items = [];
		foreach ($rows as $r) {
			$items[] = [
				'id' => (int)$r['id'], 'title' => (string)$r['title'], 'slug' => (string)$r['slug'],
				'is_active' => (int)$r['is_active'],
				'url' => site_url() . '/' . $r['slug'],
			];
		}
		api_ok(['items' => $items]);
	}

	if ($method === 'GET') {
		api_need('read');
		$r = q1("SELECT * FROM {$table} WHERE id=?", [$id]);
		if (!$r) api_fail('Не найдено', 404);
		api_ok(['item' => $r]);
	}

	if ($method === 'POST') {
		api_need('write');
		$b = api_body();
		$title = trim((string)($b['title'] ?? ''));
		if ($title === '') api_fail('Нужно поле title');
		$slug = slug_unique($table, slugify(trim((string)($b['slug'] ?? '')) ?: $title));
		$content = sanitize_html((string)($b['content'] ?? ''));
		if ($isPage) {
			q("INSERT INTO pages (title, slug, content, seo_title, seo_description, is_active, in_menu, sort, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)",
				[$title, $slug, $content, trim((string)($b['seo_title'] ?? '')), trim((string)($b['seo_description'] ?? '')),
				 isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1, (int)!empty($b['in_menu']), (int)($b['sort'] ?? 0), now(), now()]);
		} else {
			q("INSERT INTO news (title, slug, content, seo_title, seo_description, published_at, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)",
				[$title, $slug, $content, trim((string)($b['seo_title'] ?? '')), trim((string)($b['seo_description'] ?? '')),
				 (string)($b['published_at'] ?? now()), isset($b['is_active']) ? (int)(bool)$b['is_active'] : 1, now(), now()]);
		}
		cache_clear();
		api_ok(['id' => (int)last_id(), 'slug' => $slug]);
	}

	if ($method === 'PATCH' || $method === 'PUT') {
		api_need('write');
		$r = q1("SELECT * FROM {$table} WHERE id=?", [$id]);
		if (!$r) api_fail('Не найдено', 404);
		$b = api_body();
		$fields = [];
		$bind = [];
		foreach (['title' => 'str', 'seo_title' => 'str', 'seo_description' => 'str', 'is_active' => 'int'] as $k => $type) {
			if (!array_key_exists($k, $b)) continue;
			$fields[] = "$k=?";
			$bind[] = $type === 'int' ? (int)(bool)$b[$k] : trim((string)$b[$k]);
		}
		if ($isPage && array_key_exists('in_menu', $b)) { $fields[] = 'in_menu=?'; $bind[] = (int)(bool)$b['in_menu']; }
		if ($isPage && array_key_exists('sort', $b)) { $fields[] = 'sort=?'; $bind[] = (int)$b['sort']; }
		if (!$isPage && array_key_exists('published_at', $b)) { $fields[] = 'published_at=?'; $bind[] = (string)$b['published_at']; }
		if (array_key_exists('content', $b)) { $fields[] = 'content=?'; $bind[] = sanitize_html((string)$b['content']); }
		if (array_key_exists('slug', $b) && trim((string)$b['slug']) !== '') {
			$fields[] = 'slug=?';
			$bind[] = slug_unique($table, slugify((string)$b['slug']), $id);
		}
		if (!$fields) api_fail('Нет полей для изменения');
		$fields[] = 'updated_at=?';
		$bind[] = now();
		$bind[] = $id;
		q("UPDATE {$table} SET " . implode(', ', $fields) . " WHERE id=?", $bind);
		cache_clear();
		api_ok(['updated' => $id]);
	}

	if ($method === 'DELETE') {
		api_need('write');
		if (!q1("SELECT id FROM {$table} WHERE id=?", [$id])) api_fail('Не найдено', 404);
		q("DELETE FROM {$table} WHERE id=?", [$id]);
		cache_clear();
		api_ok(['deleted' => $id]);
	}

	api_fail('Метод не поддерживается', 405);
}

function api_settings(): void {
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	api_need('settings');

	if ($method === 'GET') {
		$keys = ['site_name', 'site_url', 'phone', 'email', 'address', 'worktime', 'notify_email',
			'currency', 'currency_code', 'per_page', 'cache_enabled', 'cache_ttl', 'filter_enabled',
			'home_title', 'home_text', 'meta_title_tpl', 'meta_desc_default', 'theme',
			'mail_transport', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_secure'];
		$out = [];
		foreach ($keys as $k) $out[$k] = setting($k);
		api_ok(['settings' => $out]);
	}

	if ($method === 'PATCH' || $method === 'PUT') {
		$b = api_body();
		// меняем только известные ключи: произвольные не принимаем
		$allowed = ['site_name', 'site_url', 'phone', 'email', 'address', 'worktime', 'notify_email',
			'currency', 'currency_code', 'per_page', 'cache_ttl', 'home_title', 'home_text',
			'meta_title_tpl', 'meta_desc_default', 'theme', 'head_code', 'robots_extra',
			'mail_transport', 'mail_from', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_pass', 'smtp_secure'];
		$changed = [];
		foreach ($allowed as $k) {
			if (!array_key_exists($k, $b)) continue;
			setting_save($k, trim((string)$b[$k]));
			$changed[] = $k;
		}
		foreach (['cache_enabled', 'filter_enabled'] as $k) {
			if (!array_key_exists($k, $b)) continue;
			setting_save($k, (int)(bool)$b[$k] ? '1' : '0');
			$changed[] = $k;
		}
		if (!$changed) api_fail('Нет известных полей для изменения');
		if (in_array('theme', $changed, true) && function_exists('theme_activate')) theme_activate(setting('theme'));
		cache_clear();
		api_ok(['changed' => $changed]);
	}

	api_fail('Метод не поддерживается', 405);
}

function api_media(): void {
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

	if ($method === 'GET') {
		api_need('media');
		$files = [];
		foreach (glob(ROOT . '/uploads/*') ?: [] as $f) {
			if (!is_file($f)) continue;
			if (!preg_match('#\.(jpe?g|png|gif|webp|svg|ico)$#i', $f)) continue;
			$files[] = ['name' => basename($f), 'size' => filesize($f), 'url' => api_media_url(basename($f))];
		}
		usort($files, fn($a, $b) => strcmp($b['name'], $a['name']));
		api_ok(['items' => $files, 'count' => count($files)]);
	}

	if ($method === 'POST') {
		api_need('media');
		$tmp = '';
		$cleanup = false;

		// 1. multipart: поле file
		if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
			$tmp = $_FILES['file']['tmp_name'];
		} else {
			// 2. JSON: image_base64 (data URL или чистый base64)
			$b = api_body();
			$b64 = (string)($b['image_base64'] ?? $b['base64'] ?? '');
			if ($b64 !== '') {
				if (preg_match('#^data:[^;]+;base64,#', $b64)) $b64 = preg_replace('#^data:[^;]+;base64,#', '', $b64);
				$data = base64_decode($b64, true);
				if ($data === false || strlen($data) < 100) api_fail('Некорректный base64');
				if (strlen($data) > 20 * 1024 * 1024) api_fail('Файл больше 20 МБ', 413);
				$tmp = tempnam(sys_get_temp_dir(), 'ocapi');
				file_put_contents($tmp, $data);
				$cleanup = true;
			}
		}

		if ($tmp === '') api_fail('Нужен файл: multipart «file» или JSON «image_base64»');
		if (!img_allowed($tmp)) {
			if ($cleanup) @unlink($tmp);
			api_fail('Можно загружать только изображения (JPG, PNG, GIF, WebP)');
		}

		$name = img_process($tmp);
		if ($cleanup) @unlink($tmp);
		if (!$name) api_fail('Не удалось обработать изображение', 500);

		$b = api_body();
		$attach = (int)($b['product_id'] ?? 0);
		if ($attach > 0) {
			api_need('write');
			$p = q1("SELECT * FROM products WHERE id=?", [$attach]);
			if ($p) {
				$imgs = json_decode((string)$p['images'], true) ?: [];
				$imgs[] = $name;
				q("UPDATE products SET images=?, updated_at=? WHERE id=?", [json_encode($imgs, JSON_UNESCAPED_UNICODE), now(), $attach]);
				cache_clear();
			}
		}

		api_ok(['name' => $name, 'url' => api_media_url($name),
			'thumb_url' => site_url() . '/uploads/th/' . $name,
			'attached_to' => $attach ?: null]);
	}

	if ($method === 'DELETE') {
		api_need('media');
		$name = basename((string)($_GET['name'] ?? ''));
		if ($name === '' || !preg_match('#^[A-Za-z0-9._\-]+$#', $name)) api_fail('Нужен параметр name');
		$path = ROOT . '/uploads/' . $name;
		if (!is_file($path)) api_fail('Файл не найден', 404);
		img_unlink($name);
		cache_clear();
		api_ok(['deleted' => $name]);
	}

	api_fail('Метод не поддерживается', 405);
}

function api_admin_list(string $table): void {
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') api_fail('Только чтение', 405);
	api_need('admin');
	$per = min(200, max(1, (int)($_GET['per'] ?? 50)));
	$page = max(1, (int)($_GET['page'] ?? 1));
	$off = ($page - 1) * $per;
	$total = (int)qv("SELECT COUNT(*) FROM {$table}");
	$rows = q("SELECT * FROM {$table} ORDER BY id DESC LIMIT $per OFFSET $off")->fetchAll();
	api_ok(['total' => $total, 'page' => $page, 'per' => $per, 'items' => $rows]);
}

/** Коды параметров раздела и его родителей: code => id */
function api_param_codes(int $cid): array {
	$map = [];
	foreach (cat_chain($cid) as $c) {
		foreach (params_by_category((int)$c['id']) as $pp) {
			$code = (string)($pp['code'] ?? '');
			if ($code !== '' && !isset($map[$code])) $map[$code] = (int)$pp['id'];
		}
	}
	return $map;
}

/**
 * Записать значения характеристик товара.
 * $input — объект «код или id» => значение, либо список [{param_id|code, value}].
 * Пустое значение удаляет характеристику.
 */
function api_product_params_save(int $pid, int $cid, $input): void {
	if (!is_array($input)) api_fail('params должен быть объектом «код или id» => значение');

	$codes = api_param_codes($cid);
	$pairs = [];
	foreach ($input as $k => $v) {
		if (is_array($v) && array_key_exists('value', $v)) {
			$key = $v['param_id'] ?? $v['code'] ?? $k;
			$val = (string)$v['value'];
		} else {
			$key = $k;
			$val = is_scalar($v) ? (string)$v : '';
		}
		$pairs[] = [$key, $val];
	}

	$unknown = [];
	foreach ($pairs as $pair) {
		list($key, $val) = $pair;
		$paramId = 0;
		if (is_int($key) || ctype_digit((string)$key)) {
			$paramId = (int)$key;
			if (!q1("SELECT id FROM params WHERE id=?", [$paramId])) {
				$unknown[] = (string)$key;
				continue;
			}
		} else {
			$paramId = (int)($codes[(string)$key] ?? 0);
			if (!$paramId) {
				$unknown[] = (string)$key;
				continue;
			}
		}
		q("DELETE FROM product_params WHERE product_id=? AND param_id=?", [$pid, $paramId]);
		if (trim($val) !== '') {
			q("INSERT INTO product_params (product_id, param_id, value) VALUES (?,?,?)", [$pid, $paramId, $val]);
		}
	}
	if ($unknown) {
		api_fail('Неизвестные параметры: ' . implode(', ', $unknown)
			. '. Сначала создайте их через POST /api/params', 422);
	}
}

/** Характеристики: /api/params — список, создание, правка, удаление */
function api_params(array $segs): void {
	$id = isset($segs[0]) && ctype_digit($segs[0]) ? (int)$segs[0] : 0;
	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	$types = ['number', 'string', 'bool', 'list'];

	if ($method === 'GET' && $id === 0) {
		api_need('read');
		$cid = (int)($_GET['category_id'] ?? 0);
		$rows = $cid
			? q("SELECT * FROM params WHERE category_id=? ORDER BY sort, id", [$cid])->fetchAll()
			: q("SELECT * FROM params ORDER BY category_id, sort, id")->fetchAll();
		$out = [];
		foreach ($rows as $r) {
			$out[] = [
				'id' => (int)$r['id'], 'category_id' => (int)$r['category_id'],
				'name' => (string)$r['name'], 'code' => (string)$r['code'],
				'type' => (string)$r['type'], 'unit' => (string)($r['unit'] ?? ''),
				'options' => param_options($r['options'] ?? ''),
				'sort' => (int)$r['sort'],
				'in_filter' => (int)($r['in_filter'] ?? 0),
				'in_card' => (int)($r['in_card'] ?? 0),
			];
		}
		api_ok(['items' => $out, 'count' => count($out)]);
	}

	if ($method === 'GET') {
		api_need('read');
		$r = q1("SELECT * FROM params WHERE id=?", [$id]);
		if (!$r) api_fail('Параметр не найден', 404);
		api_ok(['param' => [
			'id' => (int)$r['id'], 'category_id' => (int)$r['category_id'],
			'name' => (string)$r['name'], 'code' => (string)$r['code'],
			'type' => (string)$r['type'], 'unit' => (string)($r['unit'] ?? ''),
			'options' => param_options($r['options'] ?? ''),
			'sort' => (int)$r['sort'],
			'in_filter' => (int)($r['in_filter'] ?? 0),
			'in_card' => (int)($r['in_card'] ?? 0),
		]]);
	}

	if ($method === 'POST') {
		api_need('write');
		$b = api_body();
		$cid = (int)($b['category_id'] ?? 0);
		$name = trim((string)($b['name'] ?? ''));
		if (!$cid || !cat_by($cid)) api_fail('Нужен существующий category_id');
		if ($name === '') api_fail('Нужно поле name');

		$type = (string)($b['type'] ?? 'string');
		if (!in_array($type, $types, true)) api_fail('type: number, string, bool или list');
		$code = trim((string)($b['code'] ?? ''));
		if ($code === '') $code = slugify($name);
		$code = preg_replace('/[^a-z0-9_]/', '_', strtolower($code));
		$code = param_code_unique($cid, $code);

		$options = $b['options'] ?? null;
		if (is_array($options)) $options = json_encode(array_values($options), JSON_UNESCAPED_UNICODE);

		q("INSERT INTO params (category_id, name, code, type, unit, options, sort, in_filter, in_card, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
			[$cid, $name, $code, $type, trim((string)($b['unit'] ?? '')), $options,
			 (int)($b['sort'] ?? 0),
			 isset($b['in_filter']) ? (int)(bool)$b['in_filter'] : 1,
			 isset($b['in_card']) ? (int)(bool)$b['in_card'] : 1,
			 now(), now()]);
		cache_clear();
		api_ok(['id' => (int)last_id(), 'code' => $code]);
	}

	if ($method === 'PATCH' || $method === 'PUT') {
		api_need('write');
		$r = q1("SELECT * FROM params WHERE id=?", [$id]);
		if (!$r) api_fail('Параметр не найден', 404);
		$b = api_body();
		$fields = [];
		$bind = [];
		foreach (['name' => 'str', 'unit' => 'str', 'type' => 'str', 'sort' => 'int', 'in_filter' => 'int', 'in_card' => 'int'] as $k => $t) {
			if (!array_key_exists($k, $b)) continue;
			$v = $b[$k];
			if ($t === 'int') $v = (int)(bool)$v;
			else $v = trim((string)$v);
			if ($k === 'type' && !in_array($v, $types, true)) api_fail('type: number, string, bool или list');
			if ($k === 'name' && $v === '') api_fail('name не может быть пустым');
			$fields[] = "$k=?";
			$bind[] = $v;
		}
		if (array_key_exists('options', $b)) {
			$o = $b['options'];
			$fields[] = 'options=?';
			$bind[] = is_array($o) ? json_encode(array_values($o), JSON_UNESCAPED_UNICODE) : (string)$o;
		}
		if (array_key_exists('code', $b) && trim((string)$b['code']) !== '') {
			$code = preg_replace('/[^a-z0-9_]/', '_', strtolower(trim((string)$b['code'])));
			$fields[] = 'code=?';
			$bind[] = param_code_unique((int)$r['category_id'], $code, $id);
		}
		if (!$fields) api_fail('Нет полей для изменения');
		$fields[] = 'updated_at=?';
		$bind[] = now();
		$bind[] = $id;
		q("UPDATE params SET " . implode(', ', $fields) . " WHERE id=?", $bind);
		cache_clear();
		api_ok(['updated' => $id]);
	}

	if ($method === 'DELETE') {
		api_need('write');
		$r = q1("SELECT * FROM params WHERE id=?", [$id]);
		if (!$r) api_fail('Параметр не найден', 404);
		q("DELETE FROM product_params WHERE param_id=?", [$id]);
		q("DELETE FROM params WHERE id=?", [$id]);
		cache_clear();
		api_ok(['deleted' => $id]);
	}

	api_fail('Метод не поддерживается', 405);
}

/** Точка входа API: /api/... */
function api_dispatch(array $segs): void {
	global $nocache;
	$nocache = true;

	$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
	// предполётный запрос CORS — если агент работает из браузера
	if ($method === 'OPTIONS') {
		header('Allow: GET, POST, PATCH, PUT, DELETE, OPTIONS');
		http_response_code(204);
		exit;
	}

	$res = $segs[0] ?? '';

	// список методов доступен без токена: помогает агенту сориентироваться
	if ($res === '' || $res === 'index') api_out(api_index());

	api_auth();

	switch ($res) {
		case 'ping': api_ok(['time' => now(), 'version' => function_exists('app_version') ? app_version() : '']);
		case 'products': api_products(array_slice($segs, 1));
		case 'params': api_params(array_slice($segs, 1));
		case 'categories': api_categories(array_slice($segs, 1));
		case 'pages': api_texts('pages', array_slice($segs, 1));
		case 'news': api_texts('news', array_slice($segs, 1));
		case 'settings': api_settings();
		case 'media': api_media();
		case 'orders': api_admin_list('orders');
		case 'messages': api_admin_list('messages');
	}

	api_fail('Неизвестный метод: /api/' . $res, 404);
}
