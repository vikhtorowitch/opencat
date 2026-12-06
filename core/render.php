<?php
// OpenCat — роутер и рендеринг публичных страниц

/** Роутер */
function route_dispatch(string $p): void {
        $segs = array_values(array_filter(explode('/', trim($p, '/')), function ($s) { return $s !== ''; }));
        $n = count($segs);
        if ($n === 0) { render_home(); return; }

        switch ($segs[0]) {
                case 'catalog': route_catalog(array_slice($segs, 1)); return;
                case 'page':
                        if ($n === 2) { render_page($segs[1]); return; }
                        break;
                case 'news':
                        if ($n === 1) { render_news_list(); return; }
                        if ($n === 2) { render_news_item($segs[1]); return; }
                        break;
                case 'search': render_search((string)($_GET['q'] ?? '')); return;
                case 'contacts': render_contacts(); return;
                case 'callback': render_callback('callback'); return;
                case 'price': render_callback('price'); return;
                case 'cart': route_cart(array_slice($segs, 1)); return;
                case 'sitemap.xml': render_sitemap(); return;
                case 'robots.txt': render_robots(); return;
                case 'favicon.ico': render_favicon(); return;
                case 'theme.css': render_theme_css(); return;
                case 'theme-asset': render_theme_asset((string)($segs[1] ?? ''), (string)($segs[2] ?? '')); return;
                case 'api': api_dispatch(array_slice($segs, 1)); return;
        }

        // ЧПУ-страница без префикса: /o-kompanii
        $slug = trim($p, '/');
        $pg = q1("SELECT id FROM pages WHERE slug=? AND is_active=1", [$slug]);
        if ($pg) { render_page($slug); return; }

        render_404();
}

/** /catalog/{разделы...}/{товар} — идём по дереву разделов */
function route_catalog(array $segs): void {
        if (!$segs) { render_catalog_root(); return; }
        $t = categories_tree();
        $parentId = 0;
        $cat = null;
        $last = count($segs) - 1;
        foreach ($segs as $i => $slug) {
                $found = null;
                $childIds = $parentId ? ($t['byId'][$parentId]['children'] ?? []) : $t['root'];
                foreach ($childIds as $cid) {
                        if ($t['byId'][$cid]['slug'] === $slug) { $found = $t['byId'][$cid]; break; }
                }
                if ($found) { $cat = $found; $parentId = (int)$found['id']; continue; }
                if ($i === $last) {
                        $prod = q1("SELECT * FROM products WHERE slug=? AND is_active=1 AND category_id=?", [$slug, $parentId]);
                        if ($prod) { render_product($prod); return; }
                }
                render_404();
                return;
        }
        if ($cat) { render_category($cat); return; }
        render_catalog_root();
}

// ---------- Рендеринг ----------

/** Вывод шаблона внутри layout */
function view(string $tpl, array $vars = []): void {
        global $CTX, $nocache;
        extract($vars, EXTR_SKIP);
        ob_start();
        include theme_path($tpl . '.php');
        $inner = ob_get_clean();
        $flashes = get_flashes();
        include theme_path('layout.php');
}

/** Отдача CSS активного набора: /theme.css */
function render_theme_css(): void {
        global $nocache;
        $nocache = true;
        $f = theme_path('style.css');
        if (!is_file($f)) {
                http_response_code(404);
                header('Content-Type: text/plain; charset=utf-8');
                echo '/* style.css не найден */';
                return;
        }
        $etag = '"' . md5(theme_name() . ':' . @filemtime($f) . ':' . @filesize($f)) . '"';
        if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
                http_response_code(304);
                return;
        }
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        header('ETag: ' . $etag);
        readfile($f);
}

function render_home(): void {
        $homeTitle = setting('home_title', 'Добро пожаловать!');
        $homeText = setting('home_text');
        $desc = setting('meta_desc_default') !== '' ? setting('meta_desc_default') : excerpt($homeText, 160);
        ctx(title_of($homeTitle), $desc, '/');
        // JSON-LD для главной: сайт и организация
        ctx_jsonld([
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => setting('site_name'),
                'url' => canonical_url('/'),
                'inLanguage' => 'ru-RU',
        ]);
        if (setting('site_name') !== '') {
                $org = [
                        '@context' => 'https://schema.org',
                        '@type' => 'Organization',
                        'name' => setting('site_name'),
                        'url' => canonical_url('/'),
                ];
                $cp = ['@type' => 'ContactPoint', 'contactType' => 'customer service'];
                if (setting('phone') !== '') $cp['telephone'] = setting('phone');
                if (setting('email') !== '') $cp['email'] = setting('email');
                if (count($cp) > 2) $org['contactPoint'] = $cp;
                if (setting('address') !== '') $org['address'] = ['@type' => 'PostalAddress', 'streetAddress' => setting('address')];
                ctx_jsonld($org);
        }
        $featured = q("SELECT * FROM products WHERE is_active=1 AND is_featured=1 ORDER BY sort, id DESC LIMIT 8")->fetchAll();
        if (!$featured) $featured = q("SELECT * FROM products WHERE is_active=1 ORDER BY sort, id DESC LIMIT 8")->fetchAll();

        $roots = [];
        foreach (categories_tree()['root'] as $id) $roots[] = cat_by($id);

        view('home', ['products' => $featured, 'roots' => $roots, 'hero' => '/assets/demo/hero.jpg']);
}

function render_catalog_root(): void {
        $path = '/catalog';
        $page = max(1, (int)($_GET['page'] ?? 1));
        ctx(title_of('Каталог продукции'), '', $page > 1 ? $path . '?page=' . $page : $path);
        $subs = [];
        foreach (categories_tree()['root'] as $id) $subs[] = cat_by($id);
        $bc = breadcrumbs([['title' => 'Каталог']]);
        $per = max(1, (int)setting('per_page', '12'));
        $total = (int)qv("SELECT COUNT(*) FROM products WHERE is_active=1");
        $totalPages = $per > 0 ? (int)ceil($total / $per) : 1;
        if ($page > 1 && $page > $totalPages) { render_404(); return; }
        $offset = ($page - 1) * $per;
        $products = q("SELECT * FROM products WHERE is_active=1 ORDER BY sort, id DESC LIMIT $per OFFSET $offset")->fetchAll();
        view('category', ['cat' => null, 'subs' => $subs, 'products' => $products, 'total' => $total, 'page' => $page, 'per' => $per, 'path' => $path, 'bc' => $bc]);
}

function render_category(array $cat): void {
        $path = cat_url($cat);
        $page = max(1, (int)($_GET['page'] ?? 1));

        // фильтр по параметрам
        $pf = (array)($_GET['pf'] ?? []);
        $fgroups = [];
        $fconds = [];
        $fbind = [];
        if (setting('filter_enabled', '1') === '1') {
                $fgroups = params_filter_groups((int)$cat['id']);
                list($fconds, $fbind) = params_filter_conditions($fgroups, $pf);
        }
        $filterActive = (bool)$fconds;

        // при активном фильтре canonical ведёт на «чистый» раздел и страница закрыта от индексации
        $canonPath = $path . ($page > 1 ? '?page=' . $page : '');
        ctx(title_of($cat['title'], $cat['seo_title']),
                $cat['seo_description'] !== '' ? $cat['seo_description'] : excerpt($cat['description']),
                $filterActive ? $path : $canonPath);
        if ($filterActive) ctx_noindex('noindex,follow');
        $bc = breadcrumbs(cat_crumbs($cat));

        $subs = [];
        foreach (categories_tree()['byId'][(int)$cat['id']]['children'] ?? [] as $cid) {
                $subs[] = cat_by($cid);
        }

        $ids = cat_descendants((int)$cat['id']);
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $per = max(1, (int)setting('per_page', '12'));

        $where = "is_active=1 AND category_id IN ($ph)";
        $bind = $ids;
        if ($fconds) {
                $where .= ' AND ' . implode(' AND ', $fconds);
                $bind = array_merge($bind, $fbind);
        }

        $total = (int)qv("SELECT COUNT(*) FROM products WHERE $where", $bind);
        $totalPages = $per > 0 ? (int)ceil($total / $per) : 1;
        if ($page > 1 && $page > $totalPages) { render_404(); return; }
        $offset = ($page - 1) * $per;
        $products = q("SELECT * FROM products WHERE $where ORDER BY sort, id DESC LIMIT $per OFFSET $offset", $bind)->fetchAll();

        view('category', [
                'cat' => $cat, 'subs' => $subs, 'products' => $products, 'total' => $total,
                'page' => $page, 'per' => $per, 'path' => $path, 'bc' => $bc,
                'filter_groups' => $fgroups,
                'filter_values' => $pf,
                'filter_active' => $filterActive,
                'filter_action' => url($path),
                'filter_reset' => url($path),
                'filter_page_params' => $filterActive ? ['pf' => $pf] : [],
        ]);
}

function render_product(array $p): void {
        $path = product_url($p);
        $imgs = json_decode((string)$p['images'], true) ?: [];
        ctx(title_of($p['title'], $p['seo_title']),
                $p['seo_description'] !== '' ? $p['seo_description'] : excerpt($p['short_description'] ?: $p['description']),
                $path, 'product', $imgs[0] ?? '');
        $bc = breadcrumbs((function () use ($p) {
                $c = [];
                foreach (cat_chain((int)$p['category_id']) as $cc) $c[] = ['title' => $cc['title'], 'url' => cat_url($cc)];
                $c[] = ['title' => $p['title']];
                return $c;
        })());

        // параметры товара: только видимые в карточке
        $pParams = params_by_category((int)$p['category_id']);
        $pValues = param_values((int)$p['id']);
        $paramRows = [];
        foreach ($pParams as $pp) {
                if (empty($pp['in_card'])) continue;
                $disp = param_display($pp, $pValues[(int)$pp['id']] ?? '');
                if ($disp === '') continue;
                $paramRows[] = [
                        'id' => (int)$pp['id'], 'code' => (string)$pp['code'], 'name' => (string)$pp['name'],
                        'type' => (string)$pp['type'], 'unit' => (string)($pp['unit'] ?? ''),
                        'value' => $disp, 'raw' => (string)($pValues[(int)$pp['id']] ?? ''),
                ];
        }

        $ld = [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $p['title'],
                'description' => excerpt($p['description'] ?: $p['short_description'], 300),
        ];
        // цена не задана — не отдаём offers, иначе в разметке появится price 0
        if ((float)$p['price'] > 0) {
                $ld['offers'] = [
                        '@type' => 'Offer',
                        'price' => number_format((float)$p['price'], 2, '.', ''),
                        'priceCurrency' => currency_code(),
                        'availability' => 'https://schema.org/InStock',
                        'url' => canonical_url($path),
                ];
        }
        $ldImages = array_values(array_filter(array_map('img_abs', array_merge($imgs, variant_images((int)$p['id'])))));
        if ($ldImages) $ld['image'] = $ldImages;
        if (!empty($p['sku'])) $ld['sku'] = $p['sku'];
        if ($paramRows) {
                $ld['additionalProperty'] = array_map(function ($r) {
                        return ['@type' => 'PropertyValue', 'name' => $r['name'], 'value' => $r['value']];
                }, $paramRows);
        }
        ctx_jsonld($ld);

        $related = [];
        $cid = (int)$p['category_id'];
        if ($cid) {
                $ids = cat_descendants($cid);
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $params = $ids;
                $params[] = (int)$p['id'];
                $related = q("SELECT * FROM products WHERE is_active=1 AND category_id IN ($ph) AND id<>? ORDER BY id DESC LIMIT 4", $params)->fetchAll();
        }

        view('product', [
                'p' => $p, 'imgs' => $imgs, 'bc' => $bc, 'related' => $related, 'path' => $path,
                'param_rows' => $paramRows, 'params' => $pParams, 'param_values' => $pValues,
                'variants' => variants_of((int)$p['id']),
        ]);
}

/**
 * Форма обратной связи (обратный звонок / оптовый прайс).
 * Сохраняется как заказ без товаров с пометкой — чтобы было видно в админке.
 */
function render_callback(string $kind): void {
        global $nocache;
        $nocache = true;

        $isPrice = $kind === 'price';
        $title = $isPrice ? 'Получить оптовый прайс' : 'Заказать звонок';
        $marker = $isPrice ? 'Запрос оптового прайса' : 'Обратный звонок';
        $errors = [];
        $sent = false;

        if (is_post()) {
                check_public_csrf();
                $name = trim($_POST['name'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $email = trim($_POST['email'] ?? '');

                if ($name === '') $errors[] = 'Укажите имя.';
                if ($phone === '') $errors[] = 'Укажите телефон.';
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Проверьте e-mail.';
                if (!$errors && !rate_limit('callback:' . client_ip(), 5, 600)) {
                        $errors[] = 'Слишком много заявок. Попробуйте позже.';
                }

                if (!$errors) {
                        $comment = $marker
                                . ($email !== '' ? "\nE-mail: " . $email : '')
                                . ($isPrice ? "\nЗапрошен оптовый прайс." : '');
                        q("INSERT INTO orders (customer_name, phone, email, comment, total, status, created_at) VALUES (?,?,?,?,0,'new',?)",
                                [$name, $phone, $email, $comment, now()]);
                        $oid = (int)last_id();

                        if (function_exists('push_notify_admins')) {
                                push_notify_admins(
                                        $marker,
                                        $name . ($phone !== '' ? ', ' . $phone : '') . ' — заявка №' . $oid,
                                        url('/admin/orders.php?id=' . $oid)
                                );
                        }

                        $to = setting('notify_email', setting('email'));
                        if ($to) {
                                mail_send($to, $marker . ' — ' . setting('site_name'),
                                        "Заявка №$oid ($marker)\nИмя: $name\nТелефон: $phone"
                                        . ($email !== '' ? "\nE-mail: $email" : ''),
                                        ['reply_to' => $email, 'context' => 'заявка №' . $oid]);
                        }
                        $sent = true;
                }
        }

        ctx(title_of($title), '', '/' . $kind);
        ctx_noindex('noindex,follow');
        view('callback', [
                'kind' => $kind, 'title' => $title, 'marker' => $marker,
                'errors' => $errors, 'sent' => $sent, 'is_price' => $isPrice,
        ]);
}

function render_page(string $slug): void {
        $pg = q1("SELECT * FROM pages WHERE slug=? AND is_active=1", [$slug]);
        if (!$pg) { render_404(); return; }
        ctx(title_of($pg['title'], $pg['seo_title']),
                $pg['seo_description'] !== '' ? $pg['seo_description'] : excerpt($pg['content']),
                '/' . $pg['slug']);
        view('page', ['pg' => $pg]);
}

function render_news_list(): void {
        $page = max(1, (int)($_GET['page'] ?? 1));
        $per = 10;
        $total = (int)qv("SELECT COUNT(*) FROM news WHERE is_active=1");
        $totalPages = $per > 0 ? (int)ceil($total / $per) : 1;
        if ($page > 1 && $page > $totalPages) { render_404(); return; }
        $offset = ($page - 1) * $per;
        $items = q("SELECT * FROM news WHERE is_active=1 ORDER BY published_at DESC, id DESC LIMIT $per OFFSET $offset")->fetchAll();
        ctx(title_of('Новости'), '', '/news' . ($page > 1 ? '?page=' . $page : ''));
        view('news', ['items' => $items, 'page' => $page, 'per' => $per, 'total' => $total]);
}

function render_news_item(string $slug): void {
        $n = q1("SELECT * FROM news WHERE slug=? AND is_active=1", [$slug]);
        if (!$n) { render_404(); return; }
        ctx(title_of($n['title'], $n['seo_title']),
                $n['seo_description'] !== '' ? $n['seo_description'] : excerpt($n['content']),
                '/news/' . $n['slug'], 'article');
        view('news_item', ['n' => $n]);
}

function render_search(string $qs): void {
        global $nocache;
        $nocache = true;
        $qs = trim($qs);
        $results = [];
        if ($qs !== '') {
                $like = '%' . $qs . '%';
                $results = q("SELECT * FROM products WHERE is_active=1 AND (title LIKE ? OR short_description LIKE ? OR description LIKE ?) ORDER BY id DESC LIMIT 60", [$like, $like, $like])->fetchAll();
        }
        ctx(title_of('Поиск: «' . $qs . '»'), '', '/search' . ($qs !== '' ? '?q=' . rawurlencode($qs) : ''));
        ctx_noindex('noindex,follow');
        view('search', ['q' => $qs, 'results' => $results]);
}

function render_contacts(): void {
        global $nocache;
        $nocache = true;
        $errors = [];
        if (is_post()) {
                check_public_csrf();
                $name = trim($_POST['name'] ?? '');
                $contact = trim($_POST['contact'] ?? '');
                $msg = trim($_POST['message'] ?? '');
                $hp = trim($_POST['website'] ?? '');
                $ts = (int)($_POST['ts'] ?? 0);
                if ($hp !== '') $errors[] = 'Сообщение не отправлено.';
                elseif (time() - $ts < 3) $errors[] = 'Слишком быстро — попробуйте ещё раз.';
                elseif ($name === '' || $contact === '' || $msg === '') $errors[] = 'Заполните все поля.';
                elseif (!rate_limit('contact:' . client_ip(), 5, 600)) $errors[] = 'Слишком много сообщений. Попробуйте позже.';
                else {
                        q("INSERT INTO messages (name, contact, message, created_at) VALUES (?,?,?,?)", [$name, $contact, $msg, now()]);
                        if (function_exists('push_notify_admins')) {
                                push_notify_admins(
                                        'Новое сообщение',
                                        $name . ': ' . mb_substr($msg, 0, 120, 'UTF-8'),
                                        url('/admin/messages.php')
                                );
                        }
                        $to = setting('notify_email', setting('email'));
                        if ($to) {
                                mail_send($to, 'Новое сообщение с сайта ' . setting('site_name'),
                                        "Имя: $name\nКонтакт: $contact\n\n$msg",
                                        ['reply_to' => filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : '', 'context' => 'форма контактов']);
                        }
                        flash('Спасибо! Ваше сообщение отправлено.');
                        redirect(url('/contacts'));
                }
        }
        ctx(title_of('Контакты'), '', '/contacts');
        view('contacts', ['errors' => $errors]);
}

function render_404(): void {
        global $nocache;
        $nocache = true;
        http_response_code(404);
        ctx(title_of('Страница не найдена'), '', '/404');
        ctx_noindex('noindex,follow');
        if (!empty($GLOBALS['CTX'])) $GLOBALS['CTX']['canonical'] = '';
        view('404');
}

// ---------- Корзина ----------

function route_cart(array $segs): void {
        global $nocache;
        $nocache = true;
        $act = $segs[0] ?? '';

        if (is_post()) {
                check_public_csrf();
                if ($act === 'add') {
                        $id = (int)($_POST['id'] ?? 0);
                        $qty = max(1, (int)($_POST['qty'] ?? 1));
                        $vid = (int)($_POST['variant_id'] ?? 0);
                        if (qv("SELECT COUNT(*) FROM products WHERE id=? AND is_active=1", [$id])) {
                                // вариант должен принадлежать этому товару и быть активным
                                if ($vid) {
                                        $v = variant_by_id($vid);
                                        if (!$v || (int)$v['product_id'] !== $id || empty($v['is_active'])) $vid = 0;
                                }
                                cart_add($id, $qty, $vid);
                                flash('Товар добавлен в корзину.');
                        }
                        // только внутренний путь — защита от open redirect
                        $back = (string)($_POST['back'] ?? '');
                        if ($back === '' || $back[0] !== '/' || substr($back, 0, 2) === '//'
                                || strpos($back, '\\') !== false || strpos($back, "\n") !== false || strpos($back, "\r") !== false) {
                                $back = '/cart';
                        }
                        redirect(url($back));
                }
                if ($act === 'update') {
                        foreach ((array)($_POST['qty'] ?? []) as $key => $qty) cart_set_qty((string)$key, (int)$qty);
                        redirect(url('/cart'));
                }
                if ($act === 'remove') {
                        cart_set_qty((string)($_POST['key'] ?? ''), 0);
                        redirect(url('/cart'));
                }
                if ($act === 'order') { cart_checkout(); }
                redirect(url('/cart'));
        }

        $done = (int)($_GET['done'] ?? 0);
        ctx(title_of('Корзина'), '', '/cart');
        ctx_noindex('noindex,follow');
        view('cart', ['items' => cart_items(), 'total' => cart_total(), 'done' => $done]);
}

function cart_checkout(): void {
        $items = cart_items();
        if (!$items) redirect(url('/cart'));

        $name = trim($_POST['name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $comment = trim($_POST['comment'] ?? '');

        if ($name === '' || ($phone === '' && $email === '')) {
                flash('Укажите имя и телефон или e-mail.', 'err');
                redirect(url('/cart'));
        }
        if (!rate_limit('order:' . client_ip(), 10, 600)) {
                flash('Слишком много попыток оформления. Попробуйте позже.', 'err');
                redirect(url('/cart'));
        }

        $total = cart_total();
        $pdo = db();
        try {
                $pdo->beginTransaction();
                q("INSERT INTO orders (customer_name, phone, email, comment, total, status, created_at) VALUES (?,?,?,?,?,'new',?)",
                        [$name, $phone, $email, $comment, $total, now()]);
                $oid = (int)last_id();
                foreach ($items as $i) {
                        q("INSERT INTO order_items (order_id, product_id, title, price, qty, variant_id, variant_name) VALUES (?,?,?,?,?,?,?)",
                                [$oid, (int)$i['id'], $i['title'], $i['price'], $i['qty'], (int)$i['variant_id'], (string)$i['variant_name']]);
                }
                $pdo->commit();
        } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flash('Не удалось оформить заказ. Попробуйте ещё раз.', 'err');
                redirect(url('/cart'));
        }

        if (function_exists('push_notify_admins')) {
                push_notify_admins(
                        'Новый заказ №' . $oid,
                        $name . ' — ' . money($total),
                        url('/admin/orders.php?id=' . $oid)
                );
        }

        $to = setting('notify_email', setting('email'));
        if ($to) {
                $lines = [];
                foreach ($items as $i) {
                        $lines[] = '- ' . $i['title']
                                . ($i['variant_name'] !== '' ? ' (' . $i['variant_name'] . ')' : '')
                                . ' × ' . (int)$i['qty'] . ' = ' . money($i['sum']);
                }
                mail_send($to, 'Новый заказ №' . $oid . ' с сайта ' . setting('site_name'),
                        "Заказ №$oid на сумму " . money($total) . "\n\n" . implode("\n", $lines)
                                . "\n\nИмя: $name\nТелефон: $phone\nE-mail: $email\nКомментарий: $comment",
                        ['reply_to' => $email, 'context' => 'заказ №' . $oid]);
        }

        cart_clear();
        flash("Заказ №$oid принят! Мы свяжемся с вами.");
        redirect(url('/cart'));
}
