<?php
// OpenCat — корзина: хранится в сессии, cookie cart_id отключает кэш для покупателя
// Позиция корзины идентифицируется ключом «товар:вариант» (5:0 — товар без варианта).

function cart_raw(): array {
	return is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
}

/** Разобрать ключ корзины: «5:3» => [5, 3] */
function cart_parse_key($k): array {
	$k = (string)$k;
	if (strpos($k, ':') !== false) {
		list($p, $v) = explode(':', $k, 2);
		return [(int)$p, (int)$v];
	}
	return [(int)$k, 0];
}

/** Отметить, что у покупателя есть корзина (cookie отключает страничный кэш) */
function cart_touch(): void {
	if (empty($_COOKIE['cart_id'])) {
		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
		setcookie('cart_id', bin2hex(random_bytes(8)), [
			'expires' => time() + 2592000, 'path' => '/', 'samesite' => 'Lax',
			'httponly' => true, 'secure' => $secure,
		]);
	}
}

function cart_add(int $pid, int $qty = 1, int $vid = 0): void {
	cart_touch();
	$cur = cart_raw();
	// убираем старый формат ключа (без варианта), если он есть
	if ($vid === 0 && isset($cur[(string)$pid])) unset($cur[(string)$pid]);
	$key = $pid . ':' . $vid;
	$cur[$key] = min(999, (int)($cur[$key] ?? 0) + max(1, min(999, $qty)));
	$_SESSION['cart'] = $cur;
}

function cart_set_qty(string $key, int $qty): void {
	$cur = cart_raw();
	if ($qty <= 0) unset($cur[$key]);
	else $cur[$key] = min(999, $qty);
	$_SESSION['cart'] = $cur;
}

function cart_clear(): void {
	$_SESSION['cart'] = [];
}

function cart_items(): array {
	$raw = cart_raw();
	if (!$raw) return [];

	$lines = [];
	$pids = [];
	$vids = [];
	foreach ($raw as $k => $qty) {
		list($pid, $vid) = cart_parse_key($k);
		if ($pid <= 0) continue;
		$key = $pid . ':' . $vid;
		if (isset($lines[$key])) continue; // старый дубль ключа
		$lines[$key] = ['key' => $key, 'pid' => $pid, 'vid' => $vid, 'qty' => (int)$qty];
		$pids[$pid] = true;
		if ($vid) $vids[$vid] = true;
	}
	if (!$pids) return [];

	$ph = implode(',', array_fill(0, count($pids), '?'));
	$products = [];
	foreach (q("SELECT * FROM products WHERE id IN ($ph) AND is_active=1", array_keys($pids)) as $r) {
		$products[(int)$r['id']] = $r;
	}

	$variants = [];
	if ($vids) {
		$phv = implode(',', array_fill(0, count($vids), '?'));
		foreach (q("SELECT * FROM product_variants WHERE id IN ($phv)", array_keys($vids)) as $v) {
			$variants[(int)$v['id']] = $v;
		}
	}

	$out = [];
	foreach ($lines as $key => $ln) {
		if (!isset($products[$ln['pid']])) continue;
		$row = $products[$ln['pid']];
		$row['qty'] = $ln['qty'];
		$row['key'] = $key;
		$row['variant_id'] = 0;
		$row['variant_name'] = '';
		if ($ln['vid'] && isset($variants[$ln['vid']])) {
			$v = $variants[$ln['vid']];
			// вариант должен принадлежать этому товару; иначе считаем позицию «без варианта»
			if ((int)$v['product_id'] === $ln['pid']) {
				$row['variant_id'] = (int)$v['id'];
				$row['variant_name'] = (string)$v['name'];
			}
		}
		$row['sum'] = $row['qty'] * (float)$row['price'];
		$out[] = $row;
	}
	return $out;
}

function cart_count(): int {
	$n = 0;
	foreach (cart_raw() as $qty) $n += (int)$qty;
	return $n;
}

function cart_total(): float {
	$s = 0.0;
	foreach (cart_items() as $i) $s += (float)$i['sum'];
	return $s;
}
