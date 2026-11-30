<?php
// OpenCat — корзина: хранится в сессии, cookie cart_id отключает кэш для покупателя

function cart_raw(): array {
	return is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
}

/** Отметить, что у покупателя есть корзина (cookie отключает страничный кэш) */
function cart_touch(): void {
	if (empty($_COOKIE['cart_id'])) {
		setcookie('cart_id', bin2hex(random_bytes(8)), ['expires' => time() + 2592000, 'path' => '/', 'samesite' => 'Lax']);
	}
}

function cart_add(int $pid, int $qty = 1): void {
	cart_touch();
	$cur = cart_raw();
	$cur[$pid] = min(999, ($cur[$pid] ?? 0) + max(1, min(999, $qty)));
	$_SESSION['cart'] = $cur;
}

function cart_set_qty(int $pid, int $qty): void {
	$cur = cart_raw();
	if ($qty <= 0) unset($cur[$pid]);
	else $cur[$pid] = min(999, $qty);
	$_SESSION['cart'] = $cur;
}

function cart_clear(): void {
	$_SESSION['cart'] = [];
}

function cart_items(): array {
	$raw = cart_raw();
	if (!$raw) return [];
	$ids = array_map('intval', array_keys($raw));
	$ph = implode(',', array_fill(0, count($ids), '?'));
	$out = [];
	foreach (q("SELECT * FROM products WHERE id IN ($ph) AND is_active=1", $ids) as $r) {
		$r['qty'] = (int)$raw[(int)$r['id']];
		$r['sum'] = $r['qty'] * (float)$r['price'];
		$out[] = $r;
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
