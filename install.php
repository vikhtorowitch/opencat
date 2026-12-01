<?php
// OpenCat — установщик: создаёт config.php, таблицы БД, администратора и демо-контент
error_reporting(E_ALL);
ini_set('display_errors', '1');

define('ROOT', __DIR__);
require ROOT . '/core/functions.php';
require ROOT . '/core/cache.php';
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
        foreach (['data', 'cache/pages', 'uploads/th', 'backups', 'backups/templates'] as $d) {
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
                "CREATE TABLE IF NOT EXISTS {$p}users (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, login VARCHAR(64) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL, created_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}categories (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED DEFAULT 0, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, description TEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), image VARCHAR(255), sort INT DEFAULT 0, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY parent_id (parent_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}products (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED DEFAULT 0, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, sku VARCHAR(64), price DECIMAL(12,2) DEFAULT 0, short_description TEXT, description MEDIUMTEXT, images TEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), is_active TINYINT DEFAULT 1, sort INT DEFAULT 0, created_at DATETIME, updated_at DATETIME, KEY category_id (category_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}pages (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, content MEDIUMTEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), is_active TINYINT DEFAULT 1, in_menu TINYINT DEFAULT 0, sort INT DEFAULT 0, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}news (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, title VARCHAR(255) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE, content MEDIUMTEXT, seo_title VARCHAR(255), seo_description VARCHAR(255), published_at DATETIME, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}orders (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, customer_name VARCHAR(255), phone VARCHAR(64), email VARCHAR(128), comment TEXT, total DECIMAL(12,2) DEFAULT 0, status VARCHAR(32) DEFAULT 'new', created_at DATETIME, KEY status (status)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}order_items (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED DEFAULT 0, product_id INT UNSIGNED DEFAULT 0, title VARCHAR(255), price DECIMAL(12,2) DEFAULT 0, qty INT DEFAULT 1, variant_id INT UNSIGNED DEFAULT 0, variant_name VARCHAR(190), KEY order_id (order_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}messages (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(255), contact VARCHAR(255), message TEXT, is_read TINYINT DEFAULT 0, created_at DATETIME) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}redirects (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, from_url VARCHAR(255), to_url VARCHAR(255), code INT DEFAULT 301, KEY from_url (from_url)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NOT NULL DEFAULT 0, name VARCHAR(190) NOT NULL, code VARCHAR(190) NOT NULL, type VARCHAR(16) NOT NULL DEFAULT 'string', unit VARCHAR(32), options TEXT, sort INT DEFAULT 0, in_filter TINYINT DEFAULT 1, in_card TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY category_id (category_id), KEY code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}product_params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, param_id INT UNSIGNED NOT NULL, value TEXT, UNIQUE KEY product_param (product_id, param_id), KEY param_id (param_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
                "CREATE TABLE IF NOT EXISTS {$p}product_variants (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL, image VARCHAR(255), sort INT DEFAULT 0, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY product_id (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];
        return [
                "CREATE TABLE IF NOT EXISTS {$p}settings (skey TEXT NOT NULL PRIMARY KEY, svalue TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}users (id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT NOT NULL UNIQUE, pass_hash TEXT NOT NULL, created_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}categories (id INTEGER PRIMARY KEY AUTOINCREMENT, parent_id INTEGER DEFAULT 0, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, description TEXT, seo_title TEXT, seo_description TEXT, image TEXT, sort INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
                "CREATE TABLE IF NOT EXISTS {$p}products (id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER DEFAULT 0, title TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, sku TEXT, price NUMERIC DEFAULT 0, short_description TEXT, description TEXT, images TEXT, seo_title TEXT, seo_description TEXT, is_active INTEGER DEFAULT 1, sort INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)",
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
                                'home_title' => 'Добро пожаловать!',
                                'home_text' => 'Это демонстрационный сайт на CMS OpenCat. Зайдите в панель управления и замените демо-контент своим.',
                                'phone' => '', 'email' => '', 'address' => '', 'worktime' => '', 'notify_email' => '',
                                'currency' => '₽', 'currency_code' => 'RUB', 'per_page' => '12',
                                'cache_enabled' => '1', 'cache_ttl' => '3600',
                                'filter_enabled' => '1', 'db_version' => '3',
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
                                $demo = [
                                        // [индекс родителя, title, slug, описание]
                                        [0, 'Электроника', 'elektronika', 'Современные устройства для дома и работы.'],
                                        [0, 'Для дома', 'dlya-doma', 'Полезные вещи, которые делают жизнь уютнее.'],
                                        [0, 'Гаджеты', 'gadzhety', 'Умные устройства и аксессуары.'],
                                        [0, 'Аксессуары', 'aksessuary', 'Кабели, зарядки и мелочи.'],
                                ];
                                $catIds = [];
                                $catImg = install_demo_image([37, 99, 235], [14, 165, 233], 1);
                                foreach ($demo as $i => $d) {
                                        $pdo->prepare("INSERT INTO {$p}categories (parent_id, title, slug, description, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,?,0,1,?,?)")
                                                ->execute([$catIds[$d[0]] ?? 0, $d[1], $d[2], $d[3], $i < 2 ? $catImg : null, $now, $now]);
                                        $catIds[$i] = (int)$pdo->lastInsertId();
                                }

                                $prods = [
                                        // [индекс раздела из $demo, название, slug, артикул, цена, кратко, полное]
                                        [2, 'Умная лампа LED', 'umnaya-lampa-led', 'LMP-01', 1290, 'Свет регулируется со смартфона, 16 млн цветов.', 'Умная лампа подключается к Wi-Fi и управляется из приложения: яркость, цвет, сценарии и таймер. Работает с голосовыми помощниками.'],
                                        [2, 'Беспроводные наушники AirSound', 'naushniki-airsound', 'AIR-02', 3490, 'До 20 часов работы, активное шумоподавление.', 'Наушники с активным шумоподавлением и мягкими амбушюрами. Быстрая зарядка: 10 минут — и 3 часа музыки.'],
                                        [2, 'Повербанк 10000 mAh', 'poverbank-10000', 'PB-03', 1990, 'Быстрая зарядка 18 Вт, два порта.', 'Компактный повербанк из алюминия. Заряжает смартфон до 3 раз, есть индикатор заряда и защита от перегрева.'],
                                        [3, 'Кабель USB-C 1 м', 'kabel-usb-c', 'CBL-04', 390, 'Плетёная оплётка, поддержка 60 Вт.', 'Прочный кабель с нейлоновой оплёткой выдерживает более 10 000 перегибаний. Поддерживает зарядку до 60 Вт и передачу данных.'],
                                        [1, 'Керамическая кружка 350 мл', 'kruzhka-keramicheskaya', 'MUG-05', 450, 'Плотная керамика, можно в микроволновке.', 'Уютная кружка с матовой глазурью. Держит тепло, не скользит в руке, подходит для посудомоечной машины.'],
                                ];
                                foreach ($prods as $i => $d) {
                                        $img = install_demo_image([16 + $i * 12, 185 - $i * 8, 129 + $i * 21], [250 - $i * 10, 240 - $i * 15, 210 + $i * 5], $i + 2);
                                        $pdo->prepare("INSERT INTO {$p}products (category_id, title, slug, sku, price, short_description, description, images, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,'1',?,?)")
                                                ->execute([$catIds[$d[0]], $d[1], $d[2], $d[3], $d[4], $d[5], $d[6], json_encode($img ? [$img] : [], JSON_UNESCAPED_UNICODE), $now, $now]);
                                }
                        }

                        if ((int)$pdo->query("SELECT COUNT(*) FROM {$p}pages")->fetchColumn() === 0) {
                                $pages = [
                                        ['О компании', 'o-kompanii', '<p>Мы небольшой магазин, который тщательно отбирает товары и отвечает за их качество. Работаем с 2020 года, доставляем по всей стране.</p><h3>Почему нас выбирают</h3><ul><li>Проверенные поставщики и гарантия на весь товар</li><li>Доставка от 1 дня</li><li>Реальные консультации живых людей</li></ul>', 1],
                                        ['Доставка и оплата', 'dostavka-i-oplata', '<h3>Доставка</h3><p>Курьером по городу — на следующий день. В регионы — почтой или транспортной компанией, 3–10 дней.</p><h3>Оплата</h3><p>Картой онлайн при оформлении заказа или наличными курьеру.</p>', 1],
                                ];
                                foreach ($pages as $d) {
                                        $pdo->prepare("INSERT INTO {$p}pages (title, slug, content, in_menu, is_active, created_at, updated_at) VALUES (?,?,?,?,'1',?,?)")
                                                ->execute([$d[0], $d[1], $d[2], $d[3], $now, $now]);
                                }
                        }

                        if ((int)$pdo->query("SELECT COUNT(*) FROM {$p}news")->fetchColumn() === 0) {
                                $newsItems = [
                                        ['Мы открылись!', 'my-otkrylis', '<p>Сайт запущен! В каталоге уже доступны первые товары, а подписчики получают скидку на первый заказ.</p>'],
                                        ['Новые поступления в разделе «Гаджеты»', 'novye-postupleniya', '<p>Привезли умные лампы, наушники и повербанки. Загляните в раздел «Электроника» — там всё свежее.</p>'],
                                ];
                                foreach ($newsItems as $i => $d) {
                                        $pdo->prepare("INSERT INTO {$p}news (title, slug, content, published_at, is_active, created_at, updated_at) VALUES (?,?,?,?,'1',?,?)")
                                                ->execute([$d[0], $d[1], $d[2], date('Y-m-d 12:00:00', strtotime('-' . $i . ' day')), $now, $now]);
                                }
                        }

                        cache_clear();
                        @unlink(ROOT . '/cache/settings.php');
                } catch (Throwable $ex) {
                        $errors[] = 'Ошибка при установке: ' . $ex->getMessage();
                        @unlink(ROOT . '/config.php');
                }
        }

        if (!$errors) {
                // страница «успешно»
                ?>
                <!DOCTYPE html><html lang="ru"><head><meta charset="utf-8"><title>OpenCat — установка завершена</title>
                <style>body{font-family:system-ui,Arial,sans-serif;background:#f1f5f9;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0}.box{background:#fff;border-radius:12px;padding:34px;max-width:520px;box-shadow:0 6px 24px rgba(0,0,0,.08)}h1{color:#047857;font-size:22px}a.btn{display:inline-block;background:#1d4ed8;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;margin-right:10px}code{background:#f1f5f9;padding:2px 6px;border-radius:4px}</style>
                </head><body><div class="box">
                <h1>Сайт установлен!</h1>
                <p>Демо-разделы, товары, страницы и новости созданы — замените их своим контентом.</p>
                <?php if ($values['prefix'] !== ''): ?><p>Префикс таблиц: <code><?= e($values['prefix']) ?></code> — он записан в <code>config.php</code>.</p><?php endif; ?>
                <p><a class="btn" href="<?= e(str_replace('/install.php', '/', $_SERVER['SCRIPT_NAME'] ?: '/')) ?>">Открыть сайт</a>
                <a class="btn" href="admin/login.php">Панель управления</a></p>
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
        <p class="muted">Выполните на сервере: <code>chmod 755 data cache uploads backups</code> (или 775, в зависимости от хостинга) и обновите страницу.</p>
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
