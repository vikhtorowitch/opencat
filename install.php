<?php
// OpenCat — установщик: создаёт config.php, таблицы БД, администратора и демо-контент
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('ROOT', __DIR__);
require ROOT . '/core/functions.php';
require ROOT . '/core/cache.php';
require ROOT . '/core/theme.php';
require ROOT . '/core/update.php';
require ROOT . '/core/images.php';

$installed = is_file(ROOT . '/config.php');
$errors = [];
$values = [
        'driver' => 'mysql', 'host' => 'localhost', 'dbname' => '', 'user' => '', 'pass' => '',
        'prefix' => '',
        'site_name' => 'Мой магазин', 'admin_login' => 'admin', 'admin_pass' => '', 'admin_pass2' => '',
];

// ---------- Требования ----------
$reqs = [
        'PHP 7.4 или новее' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'Расширение PDO' => extension_loaded('pdo'),
        'Driver БД: pdo_mysql или pdo_sqlite' => extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite'),
        'Расширение GD (обработка фото)' => function_exists('imagecreatetruecolor'),
        'Поддержка WebP (желательно)' => function_exists('imagewebp'),
        'Расширение mbstring' => extension_loaded('mbstring'),
];
$reqsOk = true;
foreach ($reqs as $ok) { if (!$ok) $reqsOk = false; }

// ---------- Директории и защита ----------
function install_dirs(): array {
        $out = [];
        foreach (['data', 'cache/pages', 'uploads/th', 'backups', 'backups/templates', 'assets'] as $d) {
                $p = ROOT . '/' . $d;
                if (!is_dir($p)) @mkdir($p, 0755, true);
                $out[$d] = is_dir($p) && is_writable($p);
        }
        // защитные .htaccess
        $deny = "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n";
        foreach (['core', 'data', 'cache', 'backups', 'templates'] as $d) {
                $f = ROOT . '/' . $d . '/.htaccess';
                if (!is_file($f)) @file_put_contents($f, $deny);
        }
        $up = ROOT . '/uploads/.htaccess';
        if (!is_file($up)) {
                @file_put_contents($up, "# Запуск PHP в uploads запрещён\n<FilesMatch \"\\.(php|phtml|phar|php[0-9])\$\">\n\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n</FilesMatch>\n");
        }
        return $out;
}

// ---------- Схема БД ----------
function install_schema(string $driver, string $prefix = ''): array {
        $p = $prefix;
        if ($driver === 'mysql') return [
                "CREATE TABLE IF NOT EXISTS {$p}settings (skey VARCHAR(64) NOT NULL PRIMARY KEY, svalue TEXT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, login VARCHAR(64) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL, perms TEXT, is_active TINYINT DEFAULT 1, created_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}categories (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED DEFAULT 0, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, description TEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), image VARCHAR(255), sort INT DEFAULT 0, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY parent_id (parent_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}products (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED DEFAULT 0, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, sku VARCHAR(64), price DECIMAL(12,2) DEFAULT 0, short_description TEXT, description MEDIUMTEXT, images TEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), is_active TINYINT DEFAULT 1, is_hit TINYINT DEFAULT 0, is_new TINYINT DEFAULT 0, is_featured TINYINT DEFAULT 0, sort INT DEFAULT 0, created_at DATETIME, updated_at DATETIME, KEY category_id (category_id), KEY products_active (is_active, category_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}pages (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, content MEDIUMTEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), is_active TINYINT DEFAULT 1, in_menu TINYINT DEFAULT 0, sort INT DEFAULT 0, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}news (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, content MEDIUMTEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), published_at DATETIME, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}orders (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, customer_name VARCHAR(255), phone VARCHAR(64), email VARCHAR(128), comment TEXT, total DECIMAL(12,2) DEFAULT 0, status VARCHAR(32) DEFAULT 'new', created_at DATETIME, KEY status (status), KEY orders_created (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}order_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED DEFAULT 0, product_id INT UNSIGNED DEFAULT 0, title VARCHAR(255), price DECIMAL(12,2) DEFAULT 0, qty INT DEFAULT 1, variant_id INT UNSIGNED DEFAULT 0, variant_name VARCHAR(190), KEY order_id (order_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}messages (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), contact VARCHAR(255), message TEXT, is_read TINYINT DEFAULT 0, created_at DATETIME, KEY messages_unread (is_read, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}redirects (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, from_url VARCHAR(255), to_url VARCHAR(255), code INT DEFAULT 301, KEY from_url (from_url)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NOT NULL DEFAULT 0, name VARCHAR(190) NOT NULL, code VARCHAR(190) NOT NULL, type VARCHAR(16) NOT NULL DEFAULT 'string', unit VARCHAR(32), options TEXT, sort INT DEFAULT 0, in_filter TINYINT DEFAULT 1, in_card TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY category_id (category_id), KEY code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}product_params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, param_id INT UNSIGNED NOT NULL, value TEXT, UNIQUE KEY product_param (product_id, param_id), KEY param_id (param_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}product_variants (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL, image VARCHAR(255), sort INT DEFAULT 0, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY product_id (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];
        return [
                "CREATE TABLE IF NOT EXISTS {$p}settings (skey TEXT NOT NULL PRIMARY KEY, svalue TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}users (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL UNIQUE, pass_hash TEXT NOT NULL, perms TEXT, is_active INTEGER DEFAULT 1, created_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}categories (id INTEGER PRIMARY KEY AUTOINCREMENT, parent_id INTEGER DEFAULT 0, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, description TEXT, seo_title TEXT, seo_description TEXT, image TEXT, sort INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}products (id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER DEFAULT 0, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, sku TEXT, price NUMERIC DEFAULT 0, short_description TEXT, description TEXT, images TEXT, seo_title TEXT, seo_description TEXT, is_active INTEGER DEFAULT 1, is_hit INTEGER DEFAULT 0, is_new INTEGER DEFAULT 0, is_featured INTEGER DEFAULT 0, sort INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}pages (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, content TEXT, seo_title TEXT, seo_description TEXT, is_active INTEGER DEFAULT 1, in_menu INTEGER DEFAULT 0, sort INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}news (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, content TEXT, seo_title TEXT, seo_description TEXT, published_at TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_name TEXT, phone TEXT, email TEXT, comment TEXT, total NUMERIC DEFAULT 0, status TEXT DEFAULT 'new', created_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER DEFAULT 0, product_id INTEGER DEFAULT 0, title TEXT, price NUMERIC DEFAULT 0, qty INTEGER DEFAULT 1, variant_id INTEGER DEFAULT 0, variant_name TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}messages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, contact TEXT, message TEXT, is_read INTEGER DEFAULT 0, created_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}redirects (id INTEGER PRIMARY KEY AUTOINCREMENT, from_url TEXT, to_url TEXT, code INTEGER DEFAULT 301)",
                "CREATE TABLE IF NOT EXISTS {$p}params (id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER NOT NULL DEFAULT 0, name TEXT NOT NULL, code TEXT NOT NULL, type TEXT NOT NULL DEFAULT 'string', unit TEXT, options TEXT, sort INTEGER DEFAULT 0, in_filter INTEGER DEFAULT 1, in_card INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}product_params (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, param_id INTEGER NOT NULL, value TEXT)",
                "CREATE UNIQUE INDEX IF NOT EXISTS {$p}product_params_uniq ON {$p}product_params (product_id, param_id)",
                "CREATE INDEX IF NOT EXISTS {$p}product_params_param ON {$p}product_params (param_id)",
                "CREATE TABLE IF NOT EXISTS {$p}product_variants (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, name TEXT NOT NULL, image TEXT, sort INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
                "CREATE INDEX IF NOT EXISTS {$p}product_variants_product ON {$p}product_variants (product_id)",
                "CREATE INDEX IF NOT EXISTS {$p}products_active ON {$p}products (is_active, category_id)",
                "CREATE INDEX IF NOT EXISTS {$p}orders_created ON {$p}orders (created_at)",
                "CREATE INDEX IF NOT EXISTS {$p}messages_unread ON {$p}messages (is_read, created_at)",
        ];
}

/** Список существующих таблиц в базе (без системных) */
function install_existing_tables(PDO $pdo, string $driver): array {
        $out = [];
        try {
                if ($driver === 'sqlite') {
                        foreach ($pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name") as $r) $out[] = (string)$r[0];
                } else {
                        foreach ($pdo->query("SHOW TABLES") as $r) $out[] = (string)reset($r);
                }
        } catch (Throwable $ex) { /* база недоступна — не мешаем установке */ }
        return $out;
}

// ---------- Демо-картинки (генерируются через GD) ----------
function install_demo_image(array $rgb1, array $rgb2, int $seed): ?string {
        try {
                $w = 800; $h = 600;
                $im = @imagecreatetruecolor($w, $h);
                if (!$im) return null;
                for ($y = 0; $y < $h; $y++) {
                        $k = $y / $h;
                        $c = imagecolorallocate($im,
                                (int)round($rgb1[0] + ($rgb2[0] - $rgb1[0]) * $k),
                                (int)round($rgb1[1] + ($rgb2[1] - $rgb1[1]) * $k),
                                (int)round($rgb1[2] + ($rgb2[2] - $rgb1[2]) * $k));
                        imagefilledrectangle($im, 0, $y, $w, $y, $c);
                }
                // декоративные фигуры вместо текста (работает без шрифтов)
                $white = imagecolorallocatealpha($im, 255, 255, 255, 70);
                $dark = imagecolorallocatealpha($im, 0, 0, 0, 80);
                imagefilledellipse($im, (int)($w * 0.68), (int)($h * 0.38), 210, 210, $white);
                imagefilledellipse($im, (int)($w * 0.32), (int)($h * 0.62), 260, 260, $white);
                imagefilledrectangle($im, (int)($w * 0.18), (int)($h * 0.30), (int)($w * 0.44), (int)($h * 0.70), $dark);
                imagefilledrectangle($im, (int)($w * 0.55), (int)($h * 0.55), (int)($w * 0.82), (int)($h * 0.78), $dark);
                for ($i = 0; $i < 6; $i++) {
                        $x = ($seed * 37 + $i * 131) % $w;
                        $y = ($seed * 59 + $i * 97) % $h;
                        imagefilledellipse($im, $x, $y, 24, 24, $white);
                }

                // tempnam может вернуть false (open_basedir / нет прав на системный tmp) —
                // пробуем папки проекта, которые точно доступны на запись
                $tmp = @tempnam(sys_get_temp_dir(), 'oc');
                if ($tmp === false) {
                        foreach ([ROOT . '/data', ROOT . '/cache', ROOT . '/uploads'] as $d) {
                                if (!is_dir($d)) @mkdir($d, 0755, true);
                                if (is_dir($d) && is_writable($d)) { $tmp = @tempnam($d, 'oc'); }
                                if ($tmp !== false) break;
                        }
                }
                if ($tmp === false) { imagedestroy($im); return null; }

                $ok = @imagejpeg($im, $tmp, 90);
                imagedestroy($im);
                if (!$ok) { @unlink($tmp); return null; }

                $name = img_process($tmp);
                @unlink($tmp);
                return $name;
        } catch (Throwable $ex) {
                return null; // демо-картинка не критична: установка не должна падать
        }
}

// ---------- Установка ----------
if (is_post() && !$installed) {
        $values['driver'] = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $values['host'] = trim($_POST['host'] ?? 'localhost');
        $values['dbname'] = trim($_POST['dbname'] ?? '');
        $values['user'] = trim($_POST['user'] ?? '');
        $values['pass'] = $_POST['pass'] ?? '';
        $values['prefix'] = (string)preg_replace('/[^A-Za-z0-9_]/', '', trim($_POST['prefix'] ?? ''));
        if (strlen($values['prefix']) > 32) $values['prefix'] = substr($values['prefix'], 0, 32);
        $values['site_name'] = trim($_POST['site_name'] ?? '');
        $values['admin_login'] = trim($_POST['admin_login'] ?? '');
        $values['admin_pass'] = $_POST['admin_pass'] ?? '';
        $values['admin_pass2'] = $_POST['admin_pass2'] ?? '';

        if ($values['site_name'] === '') $errors[] = 'Введите название сайта';
        if (strlen($values['admin_login']) < 3) $errors[] = 'Логин администратора: минимум 3 символа';
        if (strlen($values['admin_pass']) < 6) $errors[] = 'Пароль администратора: минимум 6 символов';
        if ($values['admin_pass'] !== $values['admin_pass2']) $errors[] = 'Пароли не совпадают';
        if ($values['driver'] === 'mysql' && ($values['dbname'] === '' || $values['user'] === '')) $errors[] = 'Заполните имя базы данных и пользователя MySQL';
        if ($values['prefix'] !== '' && ctype_digit($values['prefix'][0])) $errors[] = 'Префикс таблиц не может начинаться с цифры (разрешены латиница, цифры и «_»).';

        if (!$errors) {
                // пробуем подключиться
                try {
                        if ($values['driver'] === 'mysql') {
                                $pdo = new PDO('mysql:host=' . $values['host'] . ';charset=utf8mb4', $values['user'], $values['pass']);
                                $pdo->exec("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '', $values['dbname']) . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                                $pdo->exec('USE `' . str_replace('`', '', $values['dbname']) . '`');
                        } else {
                                if (!is_dir(ROOT . '/data')) @mkdir(ROOT . '/data', 0755, true);
                                $pdo = new PDO('sqlite:' . ROOT . '/data/site.sqlite');
                        }
                        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                } catch (PDOException $ex) {
                        $errors[] = 'Не удалось подключиться к базе: ' . $ex->getMessage();
                }
        }

        // в базе уже есть таблицы? Если это наши таблицы — просто продолжаем (установка
        // идемпотентна). Если чужие — просим явное подтверждение, чтобы не затереть чужую БД.
        if (!$errors) {
                $existing = install_existing_tables($pdo, $values['driver']);
                $ours = array_map(function ($n) use ($values) { return $values['prefix'] . $n; },
                        ['settings', 'users', 'categories', 'products', 'pages', 'news', 'orders', 'order_items', 'messages', 'redirects']);
                $foreign = array_values(array_diff($existing, $ours));
                if ($foreign && empty($_POST['continue_ok'])) {
                        $show = array_slice($foreign, 0, 6);
                        $errors[] = 'В выбранной базе уже есть посторонние таблицы (' . implode(', ', $show)
                                . (count($foreign) > 6 ? ' и др.' : '') . '). '
                                . 'Существующие данные не удаляются, установщик лишь добавит недостающие таблицы OpenCat. '
                                . 'Если база ваша — отметьте «Продолжить установку в эту базу» и отправьте форму снова.';
                }
        }

        if (!$errors) {
                // пишем config.php
                $conf = $values['driver'] === 'sqlite'
                        ? ['driver' => 'sqlite', 'sqlite_path' => 'data/site.sqlite', 'prefix' => $values['prefix'], 'debug' => false]
                        : ['driver' => 'mysql', 'host' => $values['host'], 'dbname' => $values['dbname'], 'user' => $values['user'], 'pass' => $values['pass'], 'prefix' => $values['prefix'], 'debug' => false];
                $configPhp = "<?php\n// Конфиг OpenCat — создан установщиком\nreturn " . var_export($conf, true) . ";\n";
                if (@file_put_contents(ROOT . '/config.php', $configPhp) === false) {
                        $errors[] = 'Не удалось записать config.php — проверьте права на запись в папку сайта';
                }
        }

        if (!$errors) {
                try {
                        $p = $values['prefix'];

                        // таблицы (IF NOT EXISTS — повторный запуск после сбоя не падает)
                        foreach (install_schema($values['driver'], $p) as $sql) {
                                $pdo->exec($sql);
                        }

                        // настройки
                        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
                        $siteUrl = ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME']))), '/');
                        $seed = [
                                'site_name' => $values['site_name'],
                                'site_url' => $siteUrl,
                                'meta_title_tpl' => '{title} — {site}',
                                'meta_desc_default' => '',
                                'home_title' => 'Ящики из фанеры оптом',
                                'home_text' => 'Стильная упаковка. Декор. Плетёные изделия.',
                                'hero_neon' => '1',                                'phone' => '+7 (495) 123-45-67', 'email' => 'hello@yashiki-fanera.ru', 'address' => 'Москва, ул. Фанерная, 1', 'worktime' => 'Пн–Пт 9:00–19:00', 'notify_email' => '',
                                'currency' => '₽', 'currency_code' => 'RUB', 'per_page' => '12',
                                'cache_enabled' => '1', 'cache_ttl' => '3600',
                                'filter_enabled' => '1',
                                'db_version' => (string)(function_exists('schema_target') ? schema_target() : 4),
                                'app_version' => function_exists('app_version') ? app_version() : '',
                                'app_updated_at' => date('Y-m-d H:i:s'),
                                'theme' => 'boxes_black',
                                'head_code' => '', 'robots_extra' => '',
                        ];
                        $st = $pdo->prepare($values['driver'] === 'sqlite'
                                ? "INSERT OR IGNORE INTO {$p}settings (skey, svalue) VALUES (?,?)"
                                : "INSERT IGNORE INTO {$p}settings (skey, svalue) VALUES (?,?)");
                        foreach ($seed as $k => $v) $st->execute([$k, $v]);

                        // администратор (не перезаписываем уже созданного при повторной попытке)
                        $pdo->prepare($values['driver'] === 'sqlite'
                                ? "INSERT OR IGNORE INTO {$p}users (login, pass_hash, created_at) VALUES (?,?,?)"
                                : "INSERT IGNORE INTO {$p}users (login, pass_hash, created_at) VALUES (?,?,?)")
                                ->execute([$values['admin_login'], password_hash($values['admin_pass'], PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);

                        // папки и защитные .htaccess нужны ДО генерации демо-картинок
                        install_dirs();

                        // демо-контент (только в пустые таблицы — повторный запуск не создаёт дублей)
                        $now = date('Y-m-d H:i:s');

                        if ((int)$pdo->query("SELECT COUNT(*) FROM {$p}categories")->fetchColumn() === 0) {
                                // демо-каталог: фанерные ящики и подарочная упаковка
                                $demo = [
                                        // [индекс родителя, title, slug, описание, картинка в assets/demo]
                                        [0, 'Подарочные ящики', 'podarochnye-yashchiki', 'Подарочные ящики из фанеры с лентами и гравировкой.', 'box-001.jpg'],
                                        [0, 'Интерьерные ящики', 'interernye-yashchiki', 'Ящики для хранения и декора интерьера.', 'cat-interior.jpg'],
                                        [0, 'Плетёные корзины', 'pletenye-korziny', 'Плетёные корзины для дома и подарков.', 'cat-basket.jpg'],
                                        [0, 'Кашпо из полиротанга', 'kashpo-iz-polirotanga', 'Кашпо для растений из полиротанга.', 'cat-planter.jpg'],
                                        [0, 'Изготовление на заказ', 'izgotovlenie-na-zakaz', 'Изготовим ящики под ваши размеры и брендирование.', 'box-008.jpg'],
                                        [1, 'Подарочные ящики с гравировкой', 's-gravirovkoy', 'Ящики с логотипом или рисунком на крышке.', 'box-002.jpg'],
                                        [1, 'Ящики с лентой', 's-lentoy', 'Подарочные ящики с атласной лентой.', 'box-001.jpg'],
                                ];
                                $catIds = [];
                                foreach ($demo as $i => $d) {
                                        $pdo->prepare("INSERT INTO {$p}categories (parent_id, title, slug, description, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,1,?,?)")
                                                ->execute([$catIds[$d[0]] ?? 0, $d[1], $d[2], $d[3], $d[4], $i + 1, $now, $now]);
                                        $catIds[$i] = (int)$pdo->lastInsertId();
                                }

                                $prods = [
                                        // [индекс раздела, название, slug, артикул, цена, кратко, полное, картинка]
                                        [2, 'Ящик подарочный с ручкой', 'yashchik-s-ruchkoy', 'ЯЩ-001', 120, '30 × 20 × 15 см', 'Фанерный ящик с ручкой — универсальная упаковка для подарков и корпоративных наборов.', 'box-004.jpg'],
                                        [5, 'Ящик декоративный реечный', 'yashchik-dekorativnyy-reechnyy', 'ЯЩ-002', 110, '40 × 30 × 20 см', 'Реечный ящик из фанеры с видимыми планками — для декора и хранения.', 'box-003.jpg'],
                                        [3, 'Корзина плетёная с ручками', 'korzina-pletenaya', 'КРЗ-003', 150, '⌀ 35 см, h 20 см', 'Плетёная корзина с двумя ручками: для дома, подарков и декора.', 'cat-basket.jpg'],
                                        [4, 'Кашпо из полиротанга', 'kashpo-polirotang', 'КШ-004', 160, '⌀ 30 см, h 25 см', 'Кашпо из полиротанга — не боится влаги, подходит для интерьера и улицы.', 'cat-planter.jpg'],
                                        [1, 'Ящик подарочный №001', 'yashchik-podarochnyy-001', 'ЯЩ-005', 130, '30 × 20 × 15 см, лента', 'Стильный фанерный ящик для подарков с атласной лентой. Можно добавить логотип.', 'box-001.jpg'],
                                        [6, 'Ящик подарочный с гравировкой', 'yashchik-podarochnyy-gravirovka', 'ЯЩ-006', 150, '25 × 25 × 12 см', 'Фанерный ящик с лазерной гравировкой на крышке — логотип, надпись или рисунок.', 'box-002.jpg'],
                                        [1, 'Ящик с крышкой на магнитах', 'yashchik-na-magnitah', 'ЯЩ-007', 140, '30 × 20 × 10 см', 'Крышка держится на скрытых магнитах — аккуратный внешний вид без крепежа.', 'box-005.jpg'],
                                        [1, 'Ящик шестигранный для подарков', 'yashchik-shestigrannyy', 'ЯЩ-008', 160, '25 × 22 × 12 см', 'Необычная геометрия для запоминающейся упаковки. Натуральная фанера.', 'box-006.jpg'],
                                        [5, 'Ящик для визиток и промо', 'yashchik-dlya-vizitok', 'ЯЩ-009', 90, '20 × 12 × 8 см', 'Компактный ящик для визиток, флешек и промо-наборов с местом под печать логотипа.', 'box-008.jpg'],
                                        [2, 'Ящик-органайзер интерьерный', 'yashchik-organayzer', 'ЯЩ-010', 170, '40 × 30 × 20 см', 'Ящик для хранения вещей в интерьере: игрушки, текстиль, мелочи.', 'interior.jpg'],
                                ];
                                foreach ($prods as $i => $d) {
                                        $file = $d[7] ?? '';
                                        $images = [];
                                        if ($file !== '' && is_file(ROOT . '/assets/demo/' . $file)) {
                                                // демо-картинку прогоняем через обычную обработку загрузок:
                                                // полный вариант, миниатюра и WebP — как у фото, загруженных через админку
                                                $processed = function_exists('img_process') ? img_process(ROOT . '/assets/demo/' . $file) : null;
                                                if ($processed) {
                                                        $images[] = $processed;
                                                } else {
                                                        // GD не справился — хотя бы копируем файл, чтобы карточка не была пустой
                                                        $name = 'demo-' . $i . '-' . substr(md5($file), 0, 6) . '.jpg';
                                                        if (@copy(ROOT . '/assets/demo/' . $file, ROOT . '/uploads/' . $name)) $images[] = $name;
                                                }
                                        }
                                        // метки: первый — хит, второй — новинка, первые четыре — в «Популярные товары»
                                        $isHit = $i === 0 ? 1 : 0;
                                        $isNew = $i === 1 ? 1 : 0;
                                        $isFeatured = $i < 4 ? 1 : 0;
                                        $pdo->prepare("INSERT INTO {$p}products (category_id, title, slug, sku, price, short_description, description, images, is_active, sort, is_hit, is_new, is_featured, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?,?,?,?,?)")
                                                ->execute([$catIds[$d[0]] ?? 0, $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], json_encode($images, JSON_UNESCAPED_UNICODE), $i + 1, $isHit, $isNew, $isFeatured, $now, $now]);
                                }

                                // параметры для фильтра (свои у каждой группы разделов)
                                $params = [
                                        // [категория, название, код, тип, единица, варианты, порядок]
                                        [1, 'Материал', 'material', 'list', '', ['Фанера', 'Полиротанг', 'Бамбук'], 1],
                                        [1, 'Размер, см', 'size', 'number', 'см', null, 2],
                                        [1, 'Нанесение логотипа', 'logo', 'bool', '', null, 3],
                                        [1, 'Форма', 'shape', 'list', '', ['Квадрат', 'Прямоугольник', 'Круглая', 'Шестигранник'], 4],
                                        [0, 'Назначение', 'purpose', 'list', '', ['Подарки', 'Интерьер', 'Корпоративные'], 5],
                                ];
                                $paramIds = [];
                                foreach ($params as $d) {
                                        $pdo->prepare("INSERT INTO {$p}params (category_id, name, code, type, unit, options, sort, in_filter, in_card, created_at, updated_at) VALUES (?,?,?,?,?,?,?,1,1,?,?)")
                                                ->execute([$catIds[$d[0]] ?? 0, $d[1], $d[2], $d[3], $d[4], $d[5] ? json_encode($d[5], JSON_UNESCAPED_UNICODE) : null, $d[6], $now, $now]);
                                        $paramIds[$d[2]] = (int)$pdo->lastInsertId();
                                }

                                // значения параметров у товаров
                                $pp = [
                                        ['yashchik-s-ruchkoy', ['material' => 'Фанера', 'size' => '30', 'logo' => '1', 'shape' => 'Прямоугольник', 'purpose' => 'Подарки']],
                                        ['yashchik-dekorativnyy-reechnyy', ['material' => 'Фанера', 'size' => '40', 'logo' => '0', 'shape' => 'Прямоугольник', 'purpose' => 'Интерьер']],
                                        ['korzina-pletenaya', ['material' => 'Бамбук', 'size' => '35', 'logo' => '0', 'shape' => 'Круглая', 'purpose' => 'Интерьер']],
                                        ['kashpo-polirotang', ['material' => 'Полиротанг', 'size' => '30', 'logo' => '0', 'shape' => 'Круглая', 'purpose' => 'Интерьер']],
                                        ['yashchik-podarochnyy-001', ['material' => 'Фанера', 'size' => '30', 'logo' => '1', 'shape' => 'Квадрат', 'purpose' => 'Подарки']],
                                        ['yashchik-podarochnyy-gravirovka', ['material' => 'Фанера', 'size' => '25', 'logo' => '1', 'shape' => 'Квадрат', 'purpose' => 'Корпоративные']],
                                        ['yashchik-na-magnitah', ['material' => 'Фанера', 'size' => '30', 'logo' => '1', 'shape' => 'Прямоугольник', 'purpose' => 'Подарки']],
                                        ['yashchik-shestigrannyy', ['material' => 'Фанера', 'size' => '25', 'logo' => '0', 'shape' => 'Шестигранник', 'purpose' => 'Подарки']],
                                        ['yashchik-dlya-vizitok', ['material' => 'Фанера', 'size' => '20', 'logo' => '1', 'shape' => 'Прямоугольник', 'purpose' => 'Корпоративные']],
                                        ['yashchik-organayzer', ['material' => 'Фанера', 'size' => '40', 'logo' => '0', 'shape' => 'Прямоугольник', 'purpose' => 'Интерьер']],
                                ];
                                foreach ($pp as $row) {
                                        $pid = (int)$pdo->query("SELECT id FROM {$p}products WHERE slug=" . $pdo->quote($row[0]))->fetchColumn();
                                        if (!$pid) continue;
                                        foreach ($row[1] as $code => $val) {
                                                if (empty($paramIds[$code])) continue;
                                                $pdo->prepare("INSERT INTO {$p}product_params (product_id, param_id, value) VALUES (?,?,?)")
                                                        ->execute([$pid, $paramIds[$code], $val]);
                                        }
                                }

                                // варианты: у первого ящика два цвета ленты
                                $firstPid = (int)$pdo->query("SELECT id FROM {$p}products WHERE slug='yashchik-podarochnyy-001'")->fetchColumn();
                                if ($firstPid) {
                                        foreach ([['Лента бежевая', 'box-001.jpg', 1], ['Лента зелёная', 'box-007.jpg', 2]] as $v) {
                                                $vimg = null;
                                                if (is_file(ROOT . '/assets/demo/' . $v[1])) {
                                                        $vimg = function_exists('img_process') ? img_process(ROOT . '/assets/demo/' . $v[1]) : null;
                                                        if (!$vimg) {
                                                                $vname = 'demo-variant-' . substr(md5($v[1]), 0, 6) . '.jpg';
                                                                if (@copy(ROOT . '/assets/demo/' . $v[1], ROOT . '/uploads/' . $vname)) $vimg = $vname;
                                                        }
                                                }
                                                $pdo->prepare("INSERT INTO {$p}product_variants (product_id, name, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,1,?,?)")
                                                        ->execute([$firstPid, $v[0], $vimg, $v[2], $now, $now]);
                                        }
                                }
                        }

                        if ((int)$pdo->query("SELECT COUNT(*) FROM {$p}pages")->fetchColumn() === 0) {
                                $pages = [
                                        ['О производстве', 'o-proizvodstve', '<p>Мы производим фанерную упаковку и ящики на собственном производстве: раскрой, сборка, шлифовка и лазерная гравировка. Работаем с 2020 года, делаем небольшие партии и серийные заказы.</p><h3>Почему нас выбирают</h3><ul><li>Натуральная фанера и аккуратная сборка</li><li>Гравировка логотипа и брендирование</li><li>Индивидуальные размеры под ваш набор</li></ul>', 1],
                                        ['Оптовым покупателям', 'optovym-pokupatelyam', '<p>Работаем с корпоративными клиентами: подарочные наборы, упаковка для маркетплейсов, сувенирная продукция. Минимальная партия — 20 шт.</p><p>Пришлите логотип и пожелания — рассчитаем стоимость и сроки.</p><p><a href="/price">Получить оптовый прайс</a></p>', 1],
                                        ['Изготовление на заказ', 'izgotovlenie-na-zakaz', '<p>Изготовим ящики под ваши размеры, с гравировкой и брендированием. Минимальная партия — 20 шт., срок — 3–5 дней.</p><p><a href="/callback">Заказать звонок</a></p>', 1],
                                        ['Доставка и оплата', 'dostavka-i-oplata', '<h3>Доставка</h3><p>По Москве — курьером на следующий день. В регионы — транспортной компанией, 3–7 дней. Самовывоз со склада.</p><h3>Оплата</h3><p>Для юридических лиц — по счёту. Для частных — картой онлайн или наличными при получении.</p>', 1],
                                        ['Портфолио', 'portfolio', '<p>Здесь можно показать примеры работ: корпоративные наборы, упаковка для маркетплейсов, подарочные коллекции.</p>', 1],
                                ];
                                foreach ($pages as $d) {
                                        $pdo->prepare("INSERT INTO {$p}pages (title, slug, content, in_menu, is_active, created_at, updated_at) VALUES (?,?,?,?,'1',?,?)")
                                                ->execute([$d[0], $d[1], $d[2], $d[3], $now, $now]);
                                }
                        }

                        if ((int)$pdo->query("SELECT COUNT(*) FROM {$p}news")->fetchColumn() === 0) {
                                $newsItems = [
                                        ['Открыли производство фанерной упаковки', 'otkryli-proizvodstvo', '<p>Запустили собственный цех: раскрой фанеры, сборка ящиков и лазерная гравировка. Теперь делаем и небольшие партии, и серийные заказы.</p>'],
                                        ['Подарочные наборы к сезону', 'podarochnye-nabory-k-sezonu', '<p>Подготовили коллекцию подарочных ящиков с лентой и гравировкой — отличный вариант для корпоративных подарков.</p>'],
                                ];
                                foreach ($newsItems as $i => $d) {
                                        $pdo->prepare("INSERT INTO {$p}news (title, slug, content, published_at, is_active, created_at, updated_at) VALUES (?,?,?,?,'1',?,?)")
                                                ->execute([$d[0], $d[1], $d[2], date('Y-m-d 12:00:00', strtotime('-' . $i . ' day')), $now, $now]);
                                }
                        }

                        cache_clear();
                        @unlink(ROOT . '/cache/settings.php');
                        // сразу кладём CSS активного набора реальным файлом
                        $cssPublished = function_exists('theme_css_publish') ? theme_css_publish(true) : null;
                } catch (Throwable $ex) {
                        $errors[] = 'Ошибка при установке: ' . $ex->getMessage();
                        @unlink(ROOT . '/config.php');
                }
        }

        if (!$errors) {
                // страница «успешно»
                ?>
                <!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>OpenCat — установка завершена</title>
                <style>body{font-family:system-ui,Arial,sans-serif;background:#f1f5f9;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}.box{background:#fff;border-radius:12px;padding:34px;max-width:520px;box-shadow:0 6px 24px rgba(0,0,0,.08)}h1{color:#047857;font-size:22px}a.btn{display:inline-block;background:#1d4ed8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;margin-right:10px}code{background:#f1f5f9;padding:2px 6px;border-radius:4px}.warn{background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:8px;padding:12px 14px;font-size:14px;margin:0 0 16px}</style>
                </head><body><div class="box">
                <h1>Сайт установлен!</h1>
                <p>Демо-разделы, товары, страницы и новости созданы — замените их своим контентом.</p>
                <?php if ($values['prefix'] !== ''): ?><p>Префикс таблиц: <code><?= e($values['prefix']) ?></code> — он записан в <code>config.php</code>.</p><?php endif; ?>
                <p><a class="btn" href="<?= e(str_replace('/install.php', '/', $_SERVER['SCRIPT_NAME'] ?: '/')) ?>">Открыть сайт</a>
                <a class="btn" href="admin/login.php">Панель управления</a></p>
                <?php if (!isset($cssPublished) || $cssPublished === null): ?>
                <div class="warn"><strong>Сайт пока без оформления:</strong> PHP не смог записать <code>assets/style.css</code>.
                Дайте права на запись на папки <code>assets</code> и <code>uploads</code> (chmod 755 или 775) и просто откройте сайт ещё раз — CSS создастся автоматически.</div>
                <?php endif; ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 16px;margin-top:16px">
                <strong>Важно для безопасности:</strong> удалите файл <code>install.php</code> с сервера. Логин: <code><?= e($values['admin_login']) ?></code>, пароль — тот, что вы указали при установке.
                </div>
                </div></body></html>
                <?php
                exit;
        }
}

$dirs = install_dirs();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Установка OpenCat</title>
<style>
body{font-family:system-ui,Arial,sans-serif;background:#f1f5f9;margin:0;padding:24px;color:#1e293b}
.box{max-width:640px;margin:0 auto;background:#fff;border-radius:12px;padding:26px 30px;box-shadow:0 6px 24px rgba(0,0,0,.08)}
h1{font-size:22px;margin-top:0}
table{width:100%;border-collapse:collapse;font-size:14px;margin:14px 0}
td{padding:6px 8px;border-bottom:1px solid #e2e8f0}
.ok{color:#047857;font-weight:600}.no{color:#b91c1c;font-weight:600}
label{display:block;margin:12px 0 4px;font-size:13px;color:#64748b}
input,select{width:100%;padding:9px 12px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;box-sizing:border-box}
fieldset{border:1px solid #e2e8f0;border-radius:8px;margin:14px 0;padding:12px 16px}
legend{font-weight:600;padding:0 6px}
button{background:#1d4ed8;color:#fff;border:0;padding:12px 24px;border-radius:8px;font-size:15px;cursor:pointer;margin-top:14px}
.flash-err{background:#fef2f2;color:#991b1b;border:1px solid #fecaca;border-radius:8px;padding:10px 14px;margin:12px 0;font-size:14px}
.muted{color:#64748b;font-size:13px}
</style>
</head>
<body>
<div class="box">
<h1>Установка CMS OpenCat</h1>

<?php if ($installed): ?>
        <p>OpenCat уже установлен. Для переустановки удалите файл <code>config.php</code> с сервера (внимание: это удалит доступ к текущей базе).</p>
        <p><a href="admin/login.php">Панель управления</a> · <a href="index.php">На сайт</a></p>
<?php else: ?>

        <?php if ($errors): ?>
                <?php foreach ($errors as $er): ?><div class="flash-err"><?= e($er) ?></div><?php endforeach; ?>
        <?php endif; ?>

        <h2>1. Требования</h2>
        <table>
                <?php foreach ($reqs as $name => $ok): ?>
                <tr><td><?= e($name) ?></td><td class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? 'да' : 'НЕТ' ?></td></tr>
                <?php endforeach; ?>
        </table>

        <h2>2. Права на папки</h2>
        <table>
                <?php foreach ($dirs as $d => $ok): ?>
                <tr><td>/<?= e($d) ?></td><td class="<?= $ok ? 'ok' : 'no' ?>"><?= $ok ? 'запись разрешена' : 'нет прав на запись!' ?></td></tr>
                <?php endforeach; ?>
        </table>
        <?php if (in_array(false, $dirs, true)): ?>
        <p class="muted">Выполните на сервере: <code>chmod 755 data cache uploads backups assets</code> (или 775, в зависимости от хостинга) и обновите страницу.</p>
        <?php endif; ?>

        <?php if (!$reqsOk): ?>
        <p>Устраните требования, помеченные «НЕТ», и обновите страницу. Без них установка невозможна.</p>
        <?php else: ?>

        <form method="post">
                <h2>3. База данных</h2>
                <label>Тип базы</label>
                <select name="driver" id="driver" onchange="document.getElementById('mysqlf').style.display=this.value==='mysql'?'':'none'">
                        <option value="mysql" selected>MySQL (рекомендуется)</option>
                        <option value="sqlite" <?= extension_loaded('pdo_sqlite') ? '' : 'disabled' ?>>SQLite (один файл, подходит для небольших сайтов)</option>
                </select>

                <div id="mysqlf">
                        <label>Сервер MySQL</label><input name="host" value="<?= e($values['host']) ?>">
                        <label>Имя базы данных</label><input name="dbname" value="<?= e($values['dbname']) ?>" placeholder="opencat">
                        <label>Пользователь</label><input name="user" value="<?= e($values['user']) ?>">
                        <label>Пароль</label><input type="password" name="pass" value="">
                        <p class="muted">База будет создана автоматически, если у пользователя есть право CREATE. Таблицы создаются установщиком.</p>
                </div>

                <label>Префикс таблиц (необязательно)</label>
                <input name="prefix" value="<?= e($values['prefix']) ?>" placeholder="например oc_" maxlength="32">
                <p class="muted">Позволяет поставить несколько сайтов в одну базу. Разрешены латиница, цифры и «_», не начинать с цифры.
                Оставьте пустым для обычных имён (<code>products</code>, <code>pages</code>…).</p>

                <label class="check" style="display:flex;gap:8px;align-items:flex-start;margin-top:16px">
                        <input type="checkbox" name="continue_ok" value="1" style="width:auto;margin-top:3px" <?= !empty($_POST['continue_ok']) ? 'checked' : '' ?>>
                        <span>Продолжить установку в эту базу, даже если в ней уже есть таблицы</span>
                </label>

                <h2>4. Ваш сайт</h2>
                <label>Название сайта *</label><input name="site_name" value="<?= e($values['site_name']) ?>" required>

                <h2>5. Администратор</h2>
                <label>Логин *</label><input name="admin_login" value="<?= e($values['admin_login']) ?>" required>
                <label>Пароль (минимум 6 символов) *</label><input type="password" name="admin_pass" required>
                <label>Повторите пароль *</label><input type="password" name="admin_pass2" required>

                <button type="submit">Установить сайт</button>
        </form>
        <?php endif; ?>
<?php endif; ?>
</div>
</body>
</html>
