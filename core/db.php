<?php
// OpenCat — доступ к БД через PDO (MySQL и SQLite)

function config(): array {
	static $c = null;
	if ($c === null) {
		$c = is_file(ROOT . '/config.php') ? require ROOT . '/config.php' : [];
		if (!is_array($c)) $c = [];
	}
	return $c;
}

function db_driver(): string {
	return (config()['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
}

/** Префикс таблиц из config.php (разрешены только буквы, цифры и «_») */
function db_prefix(): string {
	static $p = null;
	if ($p === null) {
		$p = (string)preg_replace('/[^A-Za-z0-9_]/', '', (string)(config()['prefix'] ?? ''));
	}
	return $p;
}

/** Имя таблицы с префиксом: t('products') => 'oc_products' */
function t(string $table): string {
	return db_prefix() . $table;
}

/**
 * Подставляет префикс к именам таблиц в SQL-запросе.
 * Благодаря этому весь код автоматически работает с префиксом из config.php.
 * Уже префиксованные имена не затрагиваются (перед ними стоит «_» — символ слова).
 */
function sql_prefix(string $sql): string {
	$p = db_prefix();
	if ($p === '') return $sql;
	static $names = null;
	if ($names === null) {
		$names = ['settings', 'users', 'categories', 'products', 'pages', 'news', 'orders', 'order_items', 'messages', 'redirects', 'params', 'product_params'];
	}
	return (string)preg_replace('/\b(' . implode('|', $names) . ')\b/', $p . '$1', $sql);
}

function db(): PDO {
	static $pdo = null;
	if ($pdo === null) {
		$c = config();
		if (db_driver() === 'sqlite') {
			$file = !empty($c['sqlite_path']) ? $c['sqlite_path'] : 'data/site.sqlite';
			if ($file[0] !== '/') $file = ROOT . '/' . $file; // всегда абсолютный путь
			$dir = dirname($file);
			if (!is_dir($dir)) @mkdir($dir, 0755, true);
			$pdo = new PDO('sqlite:' . $file);
			$pdo->exec('PRAGMA journal_mode = WAL');
			$pdo->exec('PRAGMA busy_timeout = 5000');
		} else {
			$dsn = 'mysql:host=' . ($c['host'] ?? 'localhost') . ';dbname=' . ($c['dbname'] ?? '') . ';charset=utf8mb4';
			$pdo = new PDO($dsn, $c['user'] ?? '', $c['pass'] ?? '');
			$pdo->exec("SET NAMES utf8mb4");
		}
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}
	return $pdo;
}

/** Подготовленный запрос (имена таблиц автоматически получают префикс) */
function q(string $sql, array $params = []): PDOStatement {
	$st = db()->prepare(sql_prefix($sql));
	$st->execute($params);
	return $st;
}

/** Первая строка результата или null */
function q1(string $sql, array $params = []) {
	$r = q($sql, $params)->fetch();
	return $r === false ? null : $r;
}

/** Первая колонка первой строки */
function qv(string $sql, array $params = []) {
	return q($sql, $params)->fetchColumn();
}

/** ID последней вставленной записи */
function last_id(): string {
	return db()->lastInsertId();
}
