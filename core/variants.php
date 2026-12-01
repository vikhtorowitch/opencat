<?php
// OpenCat — варианты товара (например, цвет): название + картинка

/** Схема таблицы вариантов */
function variants_schema(): array {
	if (db_driver() === 'mysql') return [
		"CREATE TABLE IF NOT EXISTS product_variants (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, name VARCHAR(190) NOT NULL, image VARCHAR(255), sort INT DEFAULT 0, is_active TINYINT DEFAULT 1, created_at DATETIME, updated_at DATETIME, KEY product_id (product_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
	];
	return [
		"CREATE TABLE IF NOT EXISTS product_variants (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, name TEXT NOT NULL, image TEXT, sort INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)",
		"CREATE INDEX IF NOT EXISTS product_variants_product ON product_variants (product_id)",
	];
}

/** Варианты товара (по умолчанию только активные) */
function variants_of(int $pid, bool $activeOnly = true): array {
	$sql = "SELECT * FROM product_variants WHERE product_id=?" . ($activeOnly ? ' AND is_active=1' : '') . " ORDER BY sort, id";
	return q($sql, [$pid])->fetchAll();
}

function variant_by_id(int $vid): ?array {
	return q1("SELECT * FROM product_variants WHERE id=?", [$vid]);
}

/** Картинки вариантов товара (для галереи) */
function variant_images(int $pid): array {
	$out = [];
	foreach (variants_of($pid) as $v) {
		if ((string)$v['image'] !== '') $out[] = (string)$v['image'];
	}
	return $out;
}
