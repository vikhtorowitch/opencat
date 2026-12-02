<?php
// OpenCat — параметры товаров: определения в разделах, значения у товаров, фильтр каталога

/** Типы параметров */
function param_types(): array {
	return [
		'number' => 'Число',
		'string' => 'Строка',
		'bool'   => 'Да/Нет',
		'list'   => 'Список',
	];
}

function param_type_label(string $t): string {
	$m = param_types();
	return $m[$t] ?? $t;
}

/** Схема таблиц параметров (для установщика и автообновления) */
function params_schema(): array {
	if (db_driver() === 'mysql') return [
		"CREATE TABLE IF NOT EXISTS params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, category_id INT UNSIGNED NOT NULL DEFAULT 0, name VARCHAR(190) NOT NULL, code VARCHAR(190) NOT NULL, type VARCHAR(16) NOT NULL DEFAULT 'string', unit VARCHAR(32), options TEXT, sort INT DEFAULT 0, in_filter TINYINT DEFAULT 1, in_card TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY category_id (category_id), KEY code (code)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
		"CREATE TABLE IF NOT EXISTS product_params (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, param_id INT UNSIGNED NOT NULL, value TEXT, UNIQUE KEY product_param (product_id, param_id), KEY param_id (param_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
	];
	return [
		"CREATE TABLE IF NOT EXISTS params (id INTEGER PRIMARY KEY AUTOINCREMENT, category_id INTEGER NOT NULL DEFAULT 0, name TEXT NOT NULL, code TEXT NOT NULL, type TEXT NOT NULL DEFAULT 'string', unit TEXT, options TEXT, sort INTEGER DEFAULT 0, in_filter INTEGER DEFAULT 1, in_card INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
		"CREATE TABLE IF NOT EXISTS product_params (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, param_id INTEGER NOT NULL, value TEXT)",
		"CREATE UNIQUE INDEX IF NOT EXISTS product_params_uniq ON product_params (product_id, param_id)",
		"CREATE INDEX IF NOT EXISTS product_params_param ON product_params (param_id)",
	];
}

/**
 * Применить недостающие миграции схемы на уже установленном сайте.
 * Сами миграции описаны в core/update.php (schema_migrations), здесь — только
 * точка входа: она вызывается на каждом запросе и ничего не делает, когда
 * db_version актуален.
 */
function ensure_schema(): void {
	static $done = false;
	if ($done) return;
	$done = true;
	if (function_exists('update_schema')) {
		update_schema();
		return;
	}
	// запасной путь, если core/update.php почему-то не подключён
	try {
		$v = (int)setting('db_version', '1');
		if ($v < 3) {
			foreach (params_schema() as $sql) db()->exec(sql_prefix($sql));
			foreach (variants_schema() as $sql) db()->exec(sql_prefix($sql));
			ensure_column('order_items', 'variant_id', db_driver() === 'mysql' ? 'INT UNSIGNED DEFAULT 0' : 'INTEGER DEFAULT 0');
			ensure_column('order_items', 'variant_name', db_driver() === 'mysql' ? 'VARCHAR(190)' : 'TEXT');
			setting_save('db_version', '3');
		}
		if ($v < 4) {
			ensure_column('products', 'is_hit', 'TINYINT DEFAULT 0');
			ensure_column('products', 'is_new', 'TINYINT DEFAULT 0');
			ensure_column('products', 'is_featured', 'TINYINT DEFAULT 0');
			setting_save('db_version', '4');
		}
	} catch (Throwable $e) {
		// база недоступна/только для чтения — не мешаем сайту работать
	}
}

/** Добавить колонку, если её ещё нет (ошибку «уже существует» игнорируем) */
function ensure_column(string $table, string $column, string $definition): void {
	try {
		db()->exec(sql_prefix("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}"));
	} catch (Throwable $e) {
		// колонка уже есть — это нормально
	}
}

/** Варианты списка: JSON-массив строк */
function param_options(?string $json): array {
	$a = json_decode((string)$json, true);
	if (!is_array($a)) return [];
	$out = [];
	foreach ($a as $v) {
		$v = trim((string)$v);
		if ($v !== '') $out[] = $v;
	}
	return array_values(array_unique($out));
}

/** Параметры одного раздела (порядок — как в админке) */
function params_by_category(int $cid): array {
	return q("SELECT * FROM params WHERE category_id=? ORDER BY sort, id", [$cid])->fetchAll();
}

/** Значения параметров товара: param_id => value */
function param_values(int $pid): array {
	$out = [];
	foreach (q("SELECT param_id, value FROM product_params WHERE product_id=?", [$pid]) as $r) {
		$out[(int)$r['param_id']] = (string)$r['value'];
	}
	return $out;
}

/** Уникальный код параметра внутри раздела */
function param_code_unique(int $cid, string $code, int $excludeId = 0): string {
	$base = $code !== '' ? $code : 'param';
	$c = $base;
	$i = 1;
	while ((int)qv("SELECT COUNT(*) FROM params WHERE category_id=? AND code=? AND id<>?", [$cid, $c, $excludeId]) > 0) {
		$i++;
		$c = $base . '-' . $i;
		if ($i > 50) { $c = $base . '-' . substr(md5(uniqid('', true)), 0, 6); break; }
	}
	return $c;
}

/** Число без хвостовых нулей: 1290.50 => «1 290.5» */
function param_num($v): string {
	$n = (float)$v;
	$s = number_format($n, 4, '.', ' ');
	$s = rtrim(rtrim($s, '0'), '.');
	return $s === '' ? '0' : $s;
}

/** Человекочитаемое значение параметра */
function param_display(array $p, $value): string {
	$value = (string)$value;
	if ($value === '') return '';
	switch ($p['type'] ?? 'string') {
		case 'bool':
			return $value === '1' ? 'Да' : 'Нет';
		case 'number':
			$s = param_num($value);
			$unit = (string)($p['unit'] ?? '');
			return $unit !== '' ? $s . ' ' . $unit : $s;
		default:
			return $value;
	}
}

/**
 * Группы параметров для фильтра: параметры раздела и всех его подразделов.
 * Одинаковые коды объединяются, чтобы в дереве не было двух «Цветов».
 */
function params_filter_groups(int $cid): array {
	$ids = cat_descendants($cid);
	if (!$ids) return [];
	$ph = implode(',', array_fill(0, count($ids), '?'));
	$rows = q("SELECT * FROM params WHERE category_id IN ($ph) AND in_filter=1 ORDER BY sort, id", $ids)->fetchAll();

	$groups = [];
	foreach ($rows as $r) {
		$key = (string)$r['code'] !== '' ? (string)$r['code'] : ('p' . (int)$r['id']);
		if (!isset($groups[$key])) {
			$groups[$key] = [
				'key'     => $key,
				'name'    => (string)$r['name'],
				'type'    => (string)$r['type'],
				'unit'    => (string)($r['unit'] ?? ''),
				'options' => [],
				'ids'     => [],
				'min'     => null,
				'max'     => null,
			];
		}
		$groups[$key]['ids'][] = (int)$r['id'];
		if ($r['type'] === 'list') {
			foreach (param_options($r['options']) as $o) {
				if (!in_array($o, $groups[$key]['options'], true)) $groups[$key]['options'][] = $o;
			}
		}
		if ($groups[$key]['unit'] === '' && (string)($r['unit'] ?? '') !== '') {
			$groups[$key]['unit'] = (string)$r['unit'];
		}
	}

	// границы для числовых параметров — из реальных значений товаров (для ползунка)
	foreach ($groups as $key => $g) {
		if ($g['type'] !== 'number' || !$g['ids']) continue;
		$ph2 = implode(',', array_fill(0, count($g['ids']), '?'));
		$r = q1("SELECT MIN(CAST(value AS DECIMAL(20,6))) AS mn, MAX(CAST(value AS DECIMAL(20,6))) AS mx
			FROM product_params WHERE param_id IN ($ph2) AND value <> ''", $g['ids']);
		if ($r && $r['mn'] !== null) {
			$groups[$key]['min'] = (float)$r['mn'];
			$groups[$key]['max'] = (float)$r['mx'];
		}
	}

	return array_values($groups);
}

/**
 * Условия WHERE по активным фильтрам.
 * $in — массив из $_GET['pf'] (ключ = код параметра).
 * Возвращает [условия, параметры].
 */
function params_filter_conditions(array $groups, array $in): array {
	$conds = [];
	$bind = [];
	foreach ($groups as $g) {
		$k = $g['key'];
		if (!array_key_exists($k, $in)) continue;
		$v = $in[$k];
		$ids = $g['ids'];
		if (!$ids) continue;

		$inIds = implode(',', array_fill(0, count($ids), '?'));
		$base = "EXISTS (SELECT 1 FROM product_params pp WHERE pp.product_id = products.id AND pp.param_id IN ($inIds)";

		if ($g['type'] === 'list') {
			$vals = array_values(array_filter((array)$v, function ($x) { return is_string($x) && $x !== ''; }));
			if (!$vals) continue;
			$ph = implode(',', array_fill(0, count($vals), '?'));
			$conds[] = $base . " AND pp.value IN ($ph))";
			$bind = array_merge($bind, $ids, $vals);

		} elseif ($g['type'] === 'bool') {
			if ($v !== '1' && $v !== '0') continue;
			$conds[] = $base . " AND pp.value = ?)";
			$bind = array_merge($bind, $ids, [(string)$v]);

		} elseif ($g['type'] === 'number') {
			$min = is_array($v) ? trim((string)($v['min'] ?? '')) : '';
			$max = is_array($v) ? trim((string)($v['max'] ?? '')) : '';
			if ($min === '' && $max === '') continue;
			$sql = $base . " AND pp.value <> ''";
			$b = $ids;
			if ($min !== '' && is_numeric($min)) { $sql .= " AND CAST(pp.value AS DECIMAL(20,6)) >= ?"; $b[] = $min; }
			if ($max !== '' && is_numeric($max)) { $sql .= " AND CAST(pp.value AS DECIMAL(20,6)) <= ?"; $b[] = $max; }
			$sql .= ')';
			$conds[] = $sql;
			$bind = array_merge($bind, $b);

		} elseif ($g['type'] === 'string') {
			$s = is_array($v) ? '' : trim((string)$v);
			if ($s === '') continue;
			$conds[] = $base . " AND pp.value LIKE ?)";
			$bind = array_merge($bind, $ids, ['%' . $s . '%']);
		}
	}
	return [$conds, $bind];
}

/** HTML фильтра из редактируемого шаблона набора: filter.php */
function params_filter_html(array $groups, array $values, string $action, string $reset): string {
	if (!$groups) return '';
	ob_start();
	include theme_path('filter.php');
	return (string)ob_get_clean();
}
