<?php
// OpenCat — версии, миграции БД и обновление установленного сайта
//
// Как это работает:
//  - core/version.php хранит версию кода; установленная версия пишется в настройку app_version;
//  - миграции схемы БД — реестр schema_migrations(), применённая версия — в db_version;
//  - файлы обновляются из ZIP-архива релиза (админка → «Обновление»), либо вручную по FTP;
//  - config.php, uploads/, data/, cache/ и backups/ при обновлении не трогаются;
//  - правки шаблонов наборов сохраняются: новая версия файла кладётся рядом как *.new.

/** Информация о версии из core/version.php */
function app_info(): array {
	if (isset($GLOBALS['__app_info'])) return $GLOBALS['__app_info'];
	$f = ROOT . '/core/version.php';
	$v = is_file($f) ? @include $f : [];
	if (!is_array($v)) $v = [];
	$info = [
		'version' => trim((string)($v['version'] ?? '0.0.0')) ?: '0.0.0',
		'date'    => trim((string)($v['date'] ?? '')),
		'notes'   => trim((string)($v['notes'] ?? '')),
	];
	return $GLOBALS['__app_info'] = $info;
}

/** Сбросить кэш версии (после распаковки нового архива) */
function app_info_reset(): void {
	unset($GLOBALS['__app_info']);
}

function app_version(): string {
	return app_info()['version'];
}

/** Версия, записанная при последнем обновлении ('' — ещё не записывали) */
function app_version_installed(): string {
	return (string)setting('app_version', '');
}

/** Нужно ли обновление: код новее записанной версии или схема БД отстаёт */
function update_needed(): bool {
	$installed = app_version_installed();
	if ($installed === '') return true;
	if (version_compare($installed, app_version(), '<')) return true;
	return schema_current() < schema_target();
}

// ---------- Миграции схемы БД ----------

/**
 * Реестр миграций: номер => функция. Номер — версия схемы (db_version),
 * которая становится актуальной после успешного применения.
 */
function schema_migrations(): array {
	return [
		3 => function (): void {
			foreach (params_schema() as $sql) db()->exec(sql_prefix($sql));
			foreach (variants_schema() as $sql) db()->exec(sql_prefix($sql));
			ensure_column('order_items', 'variant_id', db_driver() === 'mysql' ? 'INT UNSIGNED DEFAULT 0' : 'INTEGER DEFAULT 0');
			ensure_column('order_items', 'variant_name', db_driver() === 'mysql' ? 'VARCHAR(190)' : 'TEXT');
		},
		4 => function (): void {
			ensure_column('products', 'is_hit', 'TINYINT DEFAULT 0');
			ensure_column('products', 'is_new', 'TINYINT DEFAULT 0');
			ensure_column('products', 'is_featured', 'TINYINT DEFAULT 0');
		},
		5 => function (): void {
			// индексы под частые запросы каталога и админки
			ensure_index('products', 'products_active', '(is_active, category_id)');
			ensure_index('orders', 'orders_created', '(created_at)');
			ensure_index('messages', 'messages_unread', '(is_read, created_at)');
		},
		6 => function (): void {
			// права администраторов: список разделов или «*»; пусто = полный доступ
			ensure_column('users', 'perms', 'TEXT');
			ensure_column('users', 'is_active', 'TINYINT DEFAULT 1');
		},
		7 => function (): void {
			// исправление демо-данных: из-за ошибки в установщике разделы второго
			// уровня оказались вложены в «Подарочные ящики», а подразделы подарков —
			// в «Интерьерные ящики». Правим только если видна именно эта картина,
			// чтобы не тронуть ручную сортировку.
			try {
				$gift = q1("SELECT id FROM categories WHERE slug=?", ['podarochnye-yashchiki']);
				if (!$gift) return;
				$gid = (int)$gift['id'];
				$inter = q1("SELECT id, parent_id FROM categories WHERE slug=?", ['interernye-yashchiki']);
				if (!$inter || (int)$inter['parent_id'] !== $gid) return; // уже исправлено вручную

				foreach (['interernye-yashchiki', 'pletenye-korziny', 'kashpo-iz-polirolanga', 'izgotovlenie-na-zakaz'] as $slug) {
					q("UPDATE categories SET parent_id=0 WHERE slug=? AND parent_id=?", [$slug, $gid]);
				}
				$iid = (int)$inter['id'];
				foreach (['s-gravirovkoy', 's-lentoy'] as $slug) {
					q("UPDATE categories SET parent_id=? WHERE slug=? AND parent_id=?", [$gid, $slug, $iid]);
				}
			} catch (Throwable $e) {
				// таблицы категорий нет — исправлять нечего, версию схемы не блокируем
			}
		},
		8 => function (): void {
			// Таблица вариантов могла не создаться под префиксом: sql_prefix()
			// не знал про product_variants, поэтому на сайтах с префиксом (oc_)
			// миграция 3 создавала «беспрефиксную» таблицу, а запросы после
			// исправления ищут oc_product_variants. Создаём правильную таблицу
			// и переносим данные из старой копии, если она есть.
			try {
				foreach (variants_schema() as $sql) {
					try { db()->exec(sql_prefix($sql)); } catch (Throwable $e) { /* уже есть */ }
				}

				$prefix = db_prefix();
				if ($prefix === '') return; // без префикса это одна и та же таблица

				// есть ли «беспрефиксная» копия от старой ошибки?
				if (db_driver() === 'sqlite') {
					$hasOld = (int)qv("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='product_variants'");
				} else {
					$hasOld = (int)qv("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='product_variants'");
				}
				if (!$hasOld) return;

				// в правильной таблице уже есть данные — ничего не копируем
				if ((int)qv("SELECT COUNT(*) FROM {$prefix}product_variants") > 0) return;

				$rows = db()->query("SELECT * FROM product_variants")->fetchAll();
				if (!$rows) return;

				$st = db()->prepare("INSERT INTO {$prefix}product_variants (product_id, name, image, sort, is_active, created_at, updated_at) VALUES (?,?,?,?,?,?,?)");
				foreach ($rows as $r) {
					$st->execute([
						(int)($r['product_id'] ?? 0),
						(string)($r['name'] ?? ''),
						$r['image'] ?? null,
						(int)($r['sort'] ?? 0),
						isset($r['is_active']) ? (int)$r['is_active'] : 1,
						$r['created_at'] ?? null,
						$r['updated_at'] ?? null,
					]);
				}
			} catch (Throwable $e) {
				// не блокируем версию схемы: основная причина уже исправлена
				// в списке таблиц sql_prefix()
			}
		},
		9 => function (): void {
			// Обновление демо-каталога: старые демо-товары заменяются новым
			// ассортиментом. Товары пользователя не затрагиваются.
			demo_replace_catalog();
		},
		10 => function (): void {
			// Повторная уборка: у кого миграция 9 уже прошла, но остались
			// товары от более старых поколений демо (электроника, первые ящики).
			demo_replace_catalog();
		},
		11 => function (): void {
			// Каталог из данных производителя: удаляем прежние демо-товары
			// и добавляем 57 позиций с реальными фото и описаниями.
			demo_replace_catalog();
		},
		12 => function (): void {
			// Токены API для внешнего управления контентом (в том числе ИИ-агентами).
			// Хранится только SHA-256 от токена: сам ключ показывается один раз.
			$sql = db_driver() === 'mysql'
				? "CREATE TABLE IF NOT EXISTS api_tokens (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL, token_hash CHAR(64) NOT NULL, scopes TEXT, is_active TINYINT DEFAULT 1, last_used_at DATETIME, created_at DATETIME, UNIQUE KEY token_hash (token_hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
				: "CREATE TABLE IF NOT EXISTS api_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, token_hash TEXT NOT NULL, scopes TEXT, is_active INTEGER DEFAULT 1, last_used_at TEXT, created_at TEXT)";
			db()->exec(sql_prefix($sql));
			ensure_index('api_tokens', 'api_tokens_hash', '(token_hash)');
		},
		13 => function (): void {
			// Web Push для админки: подписки устройств. В базе только ключи
			// подписки, сам endpoint — секрет, поэтому наружу не отдаём.
			$sql = db_driver() === 'mysql'
				? "CREATE TABLE IF NOT EXISTS push_subscriptions (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, endpoint_hash CHAR(64) NOT NULL, endpoint TEXT, p256dh TEXT, auth TEXT, admin_id INT UNSIGNED DEFAULT 0, user_agent VARCHAR(255), fails INT DEFAULT 0, last_ok_at DATETIME, created_at DATETIME, UNIQUE KEY push_endpoint (endpoint_hash)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
				: "CREATE TABLE IF NOT EXISTS push_subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, endpoint_hash TEXT NOT NULL UNIQUE, endpoint TEXT, p256dh TEXT, auth TEXT, admin_id INTEGER DEFAULT 0, user_agent TEXT, fails INTEGER DEFAULT 0, last_ok_at TEXT, created_at TEXT)";
			db()->exec(sql_prefix($sql));
			ensure_index('push_subscriptions', 'push_endpoint', '(endpoint_hash)');
		},
	];
}

/**
 * Заменить демо-товары новым каталогом.
 *
 * Удаляет товары, которые являются демонстрационными: известные демо-slug
 * (всех поколений) или картинки из поставки (assets/demo/… и старые копии
 * demo-… в uploads). Товары пользователя остаются. Затем добавляет
 * недостающие позиции нового каталога вместе с параметрами.
 *
 * Возвращает ['deleted' => int, 'added' => int].
 */
function demo_replace_catalog(): array {
	$res = ['deleted' => 0, 'added' => 0];
	$catalogFile = ROOT . '/core/demo_catalog.php';
	if (!is_file($catalogFile)) return $res; // неполный пакет обновления — пропускаем
	require_once $catalogFile;

	// slug нового каталога — их удалять нельзя
	$keep = [];
	foreach (demo_products() as $d) $keep[$d['slug']] = true;
	$legacy = demo_products_legacy_slugs();

	try {
		// ---------- 1. убрать старые демо-товары ----------
		foreach (q("SELECT id, slug, images FROM products")->fetchAll() as $r) {
			$slug = (string)$r['slug'];
			if (isset($keep[$slug])) continue;

			$isDemo = in_array($slug, $legacy, true);
			if (!$isDemo) {
				// картинки: файл поставки или старая копия demo-<индекс>-<хэш>.jpg
				foreach ((array)(json_decode((string)$r['images'], true) ?: []) as $f) {
					$f = (string)$f;
					if (strpos($f, 'assets/demo/') === 0 || preg_match('#^demo-\d+-[a-f0-9]+\.#i', $f)) {
						$isDemo = true;
						break;
					}
				}
			}
			if (!$isDemo) continue; // товар пользователя — не трогаем

			$pid = (int)$r['id'];
			q("DELETE FROM product_variants WHERE product_id=?", [$pid]);
			q("DELETE FROM product_params WHERE product_id=?", [$pid]);
			q("DELETE FROM products WHERE id=?", [$pid]);
			$res['deleted']++;
		}

		// осиротевшие копии демо-картинок — убираем сразу после удаления товаров
		demo_cleanup_files();

		// ---------- 2. разделы: slug -> id ----------
		$catIds = [];
		foreach (demo_categories() as $c) {
			$row = q1("SELECT id FROM categories WHERE slug=?", [$c[0]]);
			if ($row) $catIds[$c[0]] = (int)$row['id'];
		}
		if (!$catIds) return $res; // каталог не демонстрационный

		// ---------- 3. параметры по разделам ----------
		$paramIds = [];
		foreach (demo_categories() as $c) {
			if ($c[2] !== '' || empty($catIds[$c[0]])) continue;
			$cid = (int)$catIds[$c[0]];
			foreach (demo_params() as $pr) {
				[$code, $name, $type, $unit, $options, $psort] = $pr;
				$ex = q1("SELECT id FROM params WHERE category_id=? AND code=?", [$cid, $code]);
				if ($ex) {
					$paramIds[$c[0]][$code] = (int)$ex['id'];
					continue;
				}
				q("INSERT INTO params (category_id, name, code, type, unit, options, sort, in_filter, in_card, created_at, updated_at) VALUES (?,?,?,?,?,?,?,1,1,?,?)",
					[$cid, $name, $code, $type, $unit, $options ? json_encode($options, JSON_UNESCAPED_UNICODE) : null, $psort, now(), now()]);
				$paramIds[$c[0]][$code] = (int)last_id();
			}
		}

		// ---------- 4. добавить недостающие товары ----------
		$prodSort = [];
		foreach (demo_products() as $d) {
			if (empty($catIds[$d['cat']])) continue;
			if (q1("SELECT id FROM products WHERE slug=?", [$d['slug']])) continue; // уже есть

			$cid = (int)$catIds[$d['cat']];
			$img = is_file(ROOT . '/assets/demo/' . basename($d['image'])) ? $d['image'] : '';
			$images = $img !== '' ? [$img] : [];
			$prodSort[$d['cat']] = ($prodSort[$d['cat']] ?? 0) + 1;

			q("INSERT INTO products (category_id, title, slug, sku, price, short_description, description, images, is_active, sort, is_hit, is_new, is_featured, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?,?,?,?,?)",
				[$cid, $d['title'], $d['slug'], $d['sku'], $d['price'], $d['short'], $d['desc'],
					json_encode($images, JSON_UNESCAPED_UNICODE), $prodSort[$d['cat']],
					$d['hit'] ? 1 : 0, $d['new'] ? 1 : 0, $d['featured'] ? 1 : 0, now(), now()]);
			$pid = (int)last_id();
			$res['added']++;

			// значения параметров: набор раздела, для подраздела — набор родителя
			$paramCat = $d['cat'];
			if (!isset($paramIds[$paramCat])) {
				foreach (demo_categories() as $c) {
					if ($c[0] === $d['cat']) { $paramCat = $c[2] !== '' ? $c[2] : $c[0]; break; }
				}
			}
			foreach ($d['params'] as $code => $val) {
				if (empty($paramIds[$paramCat][$code])) continue;
				q("INSERT INTO product_params (product_id, param_id, value) VALUES (?,?,?)",
					[$pid, $paramIds[$paramCat][$code], $val]);
			}
		}
	} catch (Throwable $e) {
		// демо-данные не критичны: сайт должен обновиться даже при сбое
	}

	// ---------- 5. убрать осиротевшие копии демо-картинок из uploads ----------
	demo_cleanup_files();

	// ---------- 6. убрать разделы демо, которых больше нет в каталоге ----------
	// Например «Кашпо из полиротанга»: в новом каталоге таких товаров нет.
	// Удаляем только пустые разделы (без товаров и подразделов).
	try {
		$current = array_column(demo_categories(), 0);
		$obsolete = ['kashpo-iz-polirolanga', 'kashpo-iz-polirolanga'];
		foreach (array_unique($obsolete) as $slug) {
			if (in_array($slug, $current, true)) continue;
			$row = q1("SELECT id FROM categories WHERE slug=?", [$slug]);
			if (!$row) continue;
			$cid = (int)$row['id'];
			$hasProducts = (int)qv("SELECT COUNT(*) FROM products WHERE category_id=?", [$cid]);
			$hasChildren = (int)qv("SELECT COUNT(*) FROM categories WHERE parent_id=?", [$cid]);
			if ($hasProducts > 0 || $hasChildren > 0) continue;
			q("DELETE FROM product_params WHERE param_id IN (SELECT id FROM params WHERE category_id=?)", [$cid]);
			q("DELETE FROM params WHERE category_id=?", [$cid]);
			q("DELETE FROM categories WHERE id=?", [$cid]);
		}
	} catch (Throwable $e) {
		// удаление раздела не критично
	}

	return $res;
}

/**
 * Удалить копии демо-картинок в uploads, на которые больше не ссылается
 * ни один товар. Старые версии копировали демо-фото как demo-<индекс>-<хэш>.jpg.
 */
function demo_cleanup_files(): void {
	try {
		$used = [];
		foreach (q("SELECT images FROM products")->fetchAll() as $row) {
			foreach ((array)(json_decode((string)$row['images'], true) ?: []) as $f) {
				$used[basename((string)$f)] = true;
			}
		}
		foreach (['uploads', 'uploads/th'] as $dir) {
			$abs = ROOT . '/' . $dir;
			if (!is_dir($abs)) continue;
			foreach (glob($abs . '/demo-*') ?: [] as $f) {
				$name = basename($f);
				if (!preg_match('#^demo-\d+-[a-f0-9]{6}\.(jpe?g|png|webp)$#i', $name)) continue;
				$base = preg_replace('#\.(jpe?g|png|webp)$#i', '', $name);
				if (isset($used[$name]) || isset($used[$base . '.jpg']) || isset($used[$base . '.png'])) continue;
				@unlink($f);
			}
		}
	} catch (Throwable $e) {
		// уборка файлов не критична
	}
}

/** Актуальная версия схемы */
function schema_target(): int {
	$keys = array_keys(schema_migrations());
	return $keys ? (int)max($keys) : 1;
}

/** Версия схемы в базе */
function schema_current(): int {
	return (int)setting('db_version', '1');
}

/**
 * Применить недостающие миграции по порядку. Каждая удачная миграция сразу
 * записывает db_version, поэтому повторный запуск продолжит с места сбоя.
 * Возвращает список строк для журнала.
 */
function update_schema(): array {
	$lines = [];
	$cur = schema_current();
	$target = schema_target();
	if ($cur >= $target) return $lines;

	foreach (schema_migrations() as $ver => $fn) {
		if ($cur >= $ver) continue;
		try {
			$fn();
			setting_save('db_version', (string)$ver);
			$cur = $ver;
			$lines[] = 'Схема БД: миграция ' . $ver . ' применена';
		} catch (Throwable $e) {
			$lines[] = 'Схема БД: ошибка миграции ' . $ver . ' — ' . $e->getMessage();
			break;
		}
	}
	if ($cur >= $target) $lines[] = 'Схема БД актуальна: ' . $target;
	return $lines;
}

/** Добавить индекс, если его ещё нет (ошибку «уже существует» игнорируем) */
function ensure_index(string $table, string $name, string $columns): void {
	try {
		$idx = db_prefix() . $name; // имя индекса с префиксом — как в установщике
		$sql = db_driver() === 'mysql'
			? "ALTER TABLE {$table} ADD INDEX {$idx} {$columns}"
			: "CREATE INDEX IF NOT EXISTS {$idx} ON {$table} {$columns}";
		db()->exec(sql_prefix($sql));
	} catch (Throwable $e) {
		// индекс уже есть — это нормально
	}
}

// ---------- Проверка состояния ----------

/**
 * Диагностика перед обновлением: файлы, права, окружение.
 * Каждый пункт: [группа, название, всё ли хорошо, подсказка]
 */
function update_checks(): array {
	$out = [];

	$files = [
		'index.php', 'core/functions.php', 'core/update.php', 'core/version.php',
		'core/theme.php', 'core/render.php', 'admin/_boot.php', 'admin/update.php',
	];
	foreach ($files as $f) {
		$out[] = ['Файлы', $f, is_file(ROOT . '/' . $f), 'файл отсутствует — обновление неполное'];
	}

	$theme = theme_name();
	$out[] = ['Файлы', 'Набор шаблонов «' . $theme . '»', theme_valid($theme), 'в наборе не хватает обязательных файлов'];

	foreach (['cache', 'cache/pages', 'assets', 'backups', 'uploads'] as $d) {
		$p = ROOT . '/' . $d;
		$out[] = ['Права на запись', $d . '/', is_dir($p) && is_writable($p), 'нужна запись (chmod 755 или 775)'];
	}

	$zip = class_exists('ZipArchive') || class_exists('PharData');
	$out[] = ['Окружение', 'Распаковка ZIP', $zip, 'нет ZipArchive и Phar — обновляйте файлы по FTP'];

	$out[] = ['Безопасность', 'install.php удалён', !is_file(ROOT . '/install.php'), 'удалите install.php после установки'];

	return $out;
}

// ---------- Запуск обновления на месте ----------

/**
 * Завершить обновление: миграции, публикация CSS темы, сброс кэша,
 * запись установленной версии. Используется после обновления файлов по FTP
 * и после распаковки архива.
 */
function update_run(bool $force = false, bool $writeLog = true): array {
	$rep = [
		'ok' => true,
		'version' => app_version(),
		'installed' => app_version_installed(),
		'lines' => [],
		'log' => '',
	];

	$info = app_info();
	$rep['lines'][] = 'Версия в файлах: ' . $info['version'] . ($info['date'] !== '' ? ' от ' . $info['date'] : '');
	$rep['lines'][] = 'Было записано: ' . ($rep['installed'] !== '' ? $rep['installed'] : 'неизвестно');

	try {
		foreach (update_schema() as $line) $rep['lines'][] = $line;

		$css = theme_css_publish(true);
		if ($css !== null) $rep['lines'][] = 'CSS темы опубликован: ' . theme_css_rel($css);

		cache_clear();
		$rep['lines'][] = 'Кэш страниц очищен';

		setting_save('app_version', app_version());
		setting_save('app_updated_at', now());
		$rep['lines'][] = 'Установленная версия записана: ' . app_version();
	} catch (Throwable $e) {
		$rep['ok'] = false;
		$rep['lines'][] = 'Ошибка: ' . $e->getMessage();
	}

	$rep['log'] = $writeLog ? update_log_write($rep['lines']) : '';
	return $rep;
}

// ---------- Обновление файлов из архива ----------

/** Безопасный относительный путь из архива (защита от «zip slip» и выхода из папки) */
function update_safe_rel(string $path): ?string {
	$path = str_replace('\\', '/', $path);
	$path = ltrim($path, '/');
	if ($path === '' || strpos($path, "\0") !== false) return null;
	foreach (explode('/', $path) as $seg) {
		if ($seg === '' || $seg === '.' || $seg === '..') return null;
		if (!preg_match('/^[\p{L}\p{N}._\- ]+$/u', $seg)) return null;
	}
	return $path;
}

/** Пути, которые обновление никогда не перезаписывает (данные сайта) */
function update_skip_rel(string $rel): bool {
	$rel = ltrim(str_replace('\\', '/', $rel), '/');
	foreach (['config.php', '.git', 'data', 'cache', 'backups', 'uploads'] as $p) {
		if ($rel === $p || strpos($rel, $p . '/') === 0) return true;
	}
	// CSS темы генерируется из templates/<набор>/style.css
	if ($rel === 'assets/style.css' || $rel === 'assets/style.css.src') return true;
	if (preg_match('#(^|/)(Thumbs\.db|\.DS_Store|desktop\.ini)$#i', $rel)) return true;
	if (substr($rel, -4) === '.tmp' || substr($rel, -4) === '.log' || substr($rel, -4) === '.bak') return true;
	return false;
}

/** Распаковать ZIP во временную папку. Возвращает [ok, error, files] */
function update_extract(string $zip, string $dest): array {
	$out = ['ok' => false, 'error' => '', 'files' => 0];
	if (!is_dir($dest) && !@mkdir($dest, 0755, true)) {
		$out['error'] = 'Не удалось создать папку для распаковки';
		return $out;
	}

	if (class_exists('ZipArchive')) {
		$z = new ZipArchive();
		if ($z->open($zip) !== true) {
			$out['error'] = 'Не удалось открыть архив (повреждён или не ZIP)';
			return $out;
		}
		for ($i = 0; $i < $z->numFiles; $i++) {
			$name = (string)$z->getNameIndex($i);
			if ($name === '' || substr($name, -1) === '/') continue;
			$rel = update_safe_rel($name);
			if ($rel === null) {
				$out['error'] = 'Небезопасный путь в архиве: ' . $name;
				$z->close();
				return $out;
			}
			$target = $dest . '/' . $rel;
			if (!is_dir(dirname($target))) @mkdir(dirname($target), 0755, true);
			$data = $z->getFromIndex($i);
			if ($data === false || @file_put_contents($target, $data) === false) {
				$out['error'] = 'Не удалось записать ' . $rel;
				$z->close();
				return $out;
			}
			$out['files']++;
		}
		$z->close();
		$out['ok'] = true;
		return $out;
	}

	if (class_exists('PharData')) {
		try {
			$phar = new PharData($zip);
			$prefix = 'phar://' . str_replace('\\', '/', $zip) . '/';
			foreach (new RecursiveIteratorIterator($phar) as $file) {
				$path = str_replace('\\', '/', $file->getPathname());
				$rel = update_safe_rel(substr($path, strlen($prefix)));
				if ($rel === null) {
					$out['error'] = 'Небезопасный путь в архиве';
					return $out;
				}
				$target = $dest . '/' . $rel;
				if (!is_dir(dirname($target))) @mkdir(dirname($target), 0755, true);
				if (!@copy($path, $target)) {
					$out['error'] = 'Не удалось распаковать ' . $rel;
					return $out;
				}
				$out['files']++;
			}
			$out['ok'] = true;
		} catch (Throwable $e) {
			$out['error'] = 'Не удалось открыть архив: ' . $e->getMessage();
		}
		return $out;
	}

	$out['error'] = 'На сервере нет ZipArchive и Phar — обновляйте файлы по FTP';
	return $out;
}

/** Корень пакета: архив может быть с вложенной папкой вида opencat-1.1.0/ */
function update_find_root(string $dir): string {
	if (is_file($dir . '/index.php')) return $dir;
	$found = [];
	foreach (glob($dir . '/*', GLOB_ONLYDIR) ?: [] as $sub) {
		if (is_file($sub . '/index.php')) $found[] = $sub;
	}
	return count($found) === 1 ? $found[0] : $dir;
}

/** Версия из core/version.php пакета (без выполнения кода из архива) */
function update_pkg_version(string $root): string {
	$f = $root . '/core/version.php';
	if (!is_file($f)) return '';
	$src = (string)@file_get_contents($f);
	if (preg_match('/[\'"]version[\'"]\s*=>\s*[\'"]([0-9A-Za-z._\-]+)[\'"]/', $src, $m)) return $m[1];
	return '';
}

/** PHP-файлы, разрешённые в пакете обновления (остальное — не код OpenCat) */
function update_php_dirs(): array {
	return ['core', 'admin', 'templates', 'tools', 'install.php', 'index.php', 'config.sample.php'];
}

/** Найти PHP-файл вне разрешённых путей. Возвращает относительный путь или ''. */
function update_scan_php(string $root): string {
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ($it as $file) {
		if (!$file->isFile()) continue;
		$rel = str_replace('\\', '/', substr($file->getPathname(), strlen(rtrim($root, '/')) + 1));
		if (substr($rel, -4) !== '.php' && substr($rel, -5) !== '.phtml') continue;
		$ok = false;
		foreach (update_php_dirs() as $d) {
			if ($rel === $d || strpos($rel, $d . '/') === 0) { $ok = true; break; }
		}
		if (!$ok) return $rel;
	}
	return '';
}

/** Записать файл, создав папки. Атомарно: временный файл + переименование. */
function update_write(string $path, string $content): bool {
	$dir = dirname($path);
	if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return false;
	$tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
	if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
	if (!@rename($tmp, $path)) {
		@unlink($tmp);
		return false;
	}
	return true;
}

/**
 * Перенести файлы из распакованного пакета в сайт.
 * templates/ считаются пользовательскими: изменённые файлы не перезаписываются,
 * а кладутся рядом как *.new (если $overwriteTemplates = false).
 */
function update_apply_tree(string $src, bool $overwriteTemplates = false): array {
	$res = [
		'ok' => true,
		'added' => [], 'updated' => [], 'kept' => [], 'new_files' => [], 'errors' => [],
		'skipped' => 0,
	];
	$src = rtrim(str_replace('\\', '/', $src), '/');
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::SELF_FIRST
	);

	foreach ($it as $file) {
		if (!$file->isFile()) continue;
		$rel = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
		if (update_skip_rel($rel)) { $res['skipped']++; continue; }

		$dst = ROOT . '/' . $rel;
		$content = @file_get_contents($file->getPathname());
		if ($content === false) { $res['errors'][] = $rel; continue; }

		if (!is_file($dst)) {
			if (update_write($dst, $content)) $res['added'][] = $rel;
			else $res['errors'][] = $rel;
			continue;
		}

		$current = @file_get_contents($dst);
		if ($current === $content) { $res['kept'][] = $rel; continue; }

		// шаблоны наборов — пользовательский контент
		if (strpos($rel, 'templates/') === 0 && !$overwriteTemplates) {
			$newFile = $dst . '.new';
			if (@file_get_contents($newFile) !== $content) @file_put_contents($newFile, $content);
			$res['new_files'][] = $rel;
			continue;
		}

		if (update_write($dst, $content)) $res['updated'][] = $rel;
		else $res['errors'][] = $rel;
	}

	if ($res['errors']) $res['ok'] = false;
	return $res;
}

/** Что копировать в резервную копию перед обновлением */
function update_backup_paths(): array {
	return [
		'core', 'admin', 'templates', 'tools', 'assets/icons', 'assets/demo',
		'assets/logo.png', 'assets/logo-site.png', 'assets/logo-site-180.png',
		'assets/favicon.ico', 'assets/favicon-site.ico',
		'index.php', 'install.php', 'config.sample.php', 'README.md', '.htaccess',
	];
}

/** Рекурсивное копирование файла или папки */
function update_copy_tree(string $src, string $dst): void {
	if (is_file($src)) {
		if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0755, true);
		@copy($src, $dst);
		return;
	}
	if (!is_dir($src)) return;
	if (!is_dir($dst)) @mkdir($dst, 0755, true);
	foreach (glob($src . '/{*,.[!.]*}', GLOB_BRACE) ?: [] as $item) {
		if (is_dir($item)) update_copy_tree($item, $dst . '/' . basename($item));
		elseif (is_file($item)) @copy($item, $dst . '/' . basename($item));
	}
}

/** Удалить папку со всем содержимым */
function update_rmdir(string $dir): void {
	if (!is_dir($dir)) return;
	$it = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
		RecursiveIteratorIterator::CHILD_FIRST
	);
	foreach ($it as $f) {
		if ($f->isDir()) @rmdir($f->getPathname());
		else @unlink($f->getPathname());
	}
	@rmdir($dir);
}

/** Резервная копия файлов сайта перед обновлением. Возвращает путь к копии. */
function update_backup_files(): string {
	$dir = ROOT . '/backups';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	$base = 'update-' . date('Ymd-His');

	if (class_exists('ZipArchive')) {
		$zipPath = $dir . '/' . $base . '.zip';
		$z = new ZipArchive();
		if ($z->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
			foreach (update_backup_paths() as $rel) {
				$abs = ROOT . '/' . $rel;
				if (is_file($abs)) {
					$z->addFile($abs, $rel);
				} elseif (is_dir($abs)) {
					$it = new RecursiveIteratorIterator(
						new RecursiveDirectoryIterator($abs, FilesystemIterator::SKIP_DOTS)
					);
					foreach ($it as $f) {
						if (!$f->isFile()) continue;
						$sub = str_replace('\\', '/', substr($f->getPathname(), strlen(ROOT) + 1));
						$z->addFile($f->getPathname(), $sub);
					}
				}
			}
			$z->close();
			return $zipPath;
		}
	}

	// без ZipArchive — копия папкой
	$dest = $dir . '/' . $base;
	foreach (update_backup_paths() as $rel) update_copy_tree(ROOT . '/' . $rel, $dest . '/' . $rel);
	return $dest;
}

/**
 * Обновить сайт из ZIP-архива релиза.
 * Возвращает отчёт: ok, error, version, backup, lines, counts.
 */
function update_from_zip(string $zip, bool $overwriteTemplates = false, bool $force = false): array {
	$rep = [
		'ok' => false, 'error' => '', 'version' => '', 'backup' => '',
		'lines' => [], 'counts' => ['added' => 0, 'updated' => 0, 'kept' => 0, 'new' => 0, 'skipped' => 0, 'errors' => 0],
	];

	if (!is_file($zip)) { $rep['error'] = 'Архив не найден'; return $rep; }

	$tmp = ROOT . '/cache/update-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
	$ex = update_extract($zip, $tmp);
	if (!$ex['ok']) {
		update_rmdir($tmp);
		$rep['error'] = $ex['error'];
		return $rep;
	}

	$root = update_find_root($tmp);
	if (!is_file($root . '/index.php') || !is_file($root . '/core/update.php')) {
		update_rmdir($tmp);
		$rep['error'] = 'Это не архив OpenCat: нет index.php или core/update.php';
		return $rep;
	}

	// PHP-файлы разрешены только в известных папках кода — иначе архив может
	// пронести скрипт в uploads/ или data/ (они закрыты от веба, но лучше не рисковать)
	$bad = update_scan_php($root);
	if ($bad !== '') {
		update_rmdir($tmp);
		$rep['error'] = 'В архиве PHP-файл вне папок кода: ' . $bad;
		return $rep;
	}

	$pkgVersion = update_pkg_version($root);
	$rep['version'] = $pkgVersion;
	if ($pkgVersion === '') {
		update_rmdir($tmp);
		$rep['error'] = 'В архиве нет core/version.php — не удалось определить версию';
		return $rep;
	}

	$fileVersion = app_version();
	$installed = app_version_installed();
	if (version_compare($pkgVersion, $fileVersion, '<')) {
		update_rmdir($tmp);
		$rep['error'] = 'Архив старше файлов на сервере (' . $pkgVersion . ' < ' . $fileVersion
			. ') — обновление отменено, чтобы не откатить код назад.';
		return $rep;
	}
	if (!$force && $installed !== '' && version_compare($pkgVersion, $installed, '<=')) {
		update_rmdir($tmp);
		$rep['error'] = 'Версия ' . $pkgVersion . ' уже установлена. Отметьте «Переустановить», если нужно применить повторно.';
		return $rep;
	}

	$rep['lines'][] = 'Архив: ' . $ex['files'] . ' файлов, версия ' . $pkgVersion;
	$rep['lines'][] = 'Резервная копия: ' . ($rep['backup'] = update_backup_files());
	$rep['lines'][] = 'Копия текущих файлов сохранена — при сбое её можно вернуть';

	$res = update_apply_tree($root, $overwriteTemplates);
	$rep['counts'] = [
		'added' => count($res['added']),
		'updated' => count($res['updated']),
		'kept' => count($res['kept']),
		'new' => count($res['new_files']),
		'skipped' => $res['skipped'],
		'errors' => count($res['errors']),
	];
	$rep['lines'][] = 'Добавлено файлов: ' . $rep['counts']['added']
		. ', обновлено: ' . $rep['counts']['updated']
		. ', без изменений: ' . $rep['counts']['kept'];
	if ($rep['counts']['new']) {
		$rep['lines'][] = 'Шаблоны с вашими правками сохранены, новые версии — рядом с расширением .new: '
			. implode(', ', array_slice($res['new_files'], 0, 8))
			. (count($res['new_files']) > 8 ? ' и др.' : '');
	}
	if ($res['errors']) {
		$rep['lines'][] = 'Не удалось записать: ' . implode(', ', array_slice($res['errors'], 0, 8));
	}

	// новые файлы уже на месте: сбрасываем кэши версии и наборов
	app_info_reset();
	theme_reset();

	$run = update_run(true, false);
	foreach ($run['lines'] as $line) $rep['lines'][] = $line;
	$rep['ok'] = $run['ok'] && $res['ok'];

	update_rmdir($tmp);
	$rep['log'] = update_log_write($rep['lines']);
	return $rep;
}

// ---------- Журнал обновлений ----------

/** Записать журнал обновления в backups/update-ГГГГММДД-ЧЧММСС.log */
function update_log_write(array $lines): string {
	$dir = ROOT . '/backups';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	$f = $dir . '/update-' . date('Ymd-His') . '.log';
	@file_put_contents($f, 'OpenCat update ' . now() . "\n" . implode("\n", $lines) . "\n", LOCK_EX);
	return $f;
}

/** Последние журналы обновления (новые первыми) */
function update_history(int $limit = 5): array {
	$files = glob(ROOT . '/backups/update-*.log') ?: [];
	usort($files, function ($a, $b) { return filemtime($b) - filemtime($a); });
	return array_slice($files, 0, max(1, $limit));
}
