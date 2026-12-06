<?php
// OpenCat — Web Push для админки: VAPID, шифрование, отправка.
//
// Работает без библиотек и Composer: только openssl (ECDH, ES256, AES-128-GCM).
// Уведомления приходят администраторам на устройства, где включена подписка
// (см. админка → «Уведомления»). Сайт при этом в PWA не превращается.

/** Найти рабочий openssl.cnf (некоторые хостинги его не указывают в php.ini) */
function push_openssl_config(): string {
	static $found = null;
	if ($found !== null) return $found;

	$candidates = [];
	$env = getenv('OPENSSL_CONF');
	if ($env) $candidates[] = $env;
	$bin = str_replace('\\', '/', dirname((string)PHP_BINARY));
	$candidates[] = $bin . '/extras/ssl/openssl.cnf';
	$candidates[] = $bin . '/openssl.cnf';
	$candidates[] = $bin . '/../ssl/openssl.cnf';
	$candidates[] = '/etc/ssl/openssl.cnf';
	$candidates[] = '/etc/pki/tls/openssl.cnf';
	$candidates[] = '/usr/local/ssl/openssl.cnf';
	$candidates[] = '/usr/local/etc/openssl/openssl.cnf';
	$candidates[] = '/opt/homebrew/etc/openssl@3/openssl.cnf';

	foreach ($candidates as $c) {
		if ($c !== '' && is_file($c)) { $found = $c; return $found; }
	}
	$found = '';
	return $found;
}

/** Создать EC-ключ P-256 (при необходимости — с явным конфигом OpenSSL) */
function push_ec_new() {
	$opts = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
	$key = @openssl_pkey_new($opts);
	if ($key) return $key;

	// OpenSSL не нашёл свой конфиг — пробуем передать его явно
	$cfg = push_openssl_config();
	if ($cfg === '') {
		push_log('openssl: нет рабочего openssl.cnf, ключ создать нельзя');
		return false;
	}
	$opts['config'] = $cfg;
	$key = @openssl_pkey_new($opts);
	if (!$key) push_log('openssl: конфиг ' . $cfg . ' не помог');
	return $key;
}

/** Экспорт ключа в PEM (тоже умеет явный конфиг) */
function push_pem_export($key): string {
	$pem = '';
	if (@openssl_pkey_export($key, $pem) && $pem !== '') return $pem;
	$cfg = push_openssl_config();
	if ($cfg !== '' && @openssl_pkey_export($key, $pem, null, ['config' => $cfg]) && $pem !== '') {
		return $pem;
	}
	return '';
}

/** base64url без выравнивания */
function push_b64url(string $bin): string {
	return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function push_b64url_decode(string $s): string {
	$s = strtr($s, '-_', '+/');
	$pad = strlen($s) % 4;
	if ($pad) $s .= str_repeat('=', 4 - $pad);
	$out = base64_decode($s, true);
	return $out === false ? '' : $out;
}

/** HMAC-SHA256 как ключ для HKDF-Extract */
function push_hkdf_extract(string $salt, string $ikm): string {
	return hash_hmac('sha256', $ikm, $salt, true);
}

/** HKDF-Expand (RFC 5869) */
function push_hkdf_expand(string $prk, string $info, int $len): string {
	$out = '';
	$t = '';
	$i = 1;
	while (strlen($out) < $len) {
		$t = hash_hmac('sha256', $t . $info . chr($i), $prk, true);
		$out .= $t;
		$i++;
		if ($i > 255) break;
	}
	return substr($out, 0, $len);
}

/** Публичный ключ (raw, 65 байт) → PEM для openssl */
function push_raw_to_pem(string $raw): string {
	if (strlen($raw) !== 65 || $raw[0] !== "\x04") return '';
	$der = "\x30\x59\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x03\x42\x00" . $raw;
	return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Пара ключей VAPID: создать, если ещё нет. Возвращает [pem, public_raw] */
function push_vapid_keys(): array {
	$pem = (string)setting('push_vapid_private');
	$pub = push_b64url_decode((string)setting('push_vapid_public'));

	if ($pem !== '' && strlen($pub) === 65) {
		return [$pem, $pub];
	}

	$res = push_ec_new();
	if (!$res) return ['', ''];
	$details = openssl_pkey_get_details($res);
	if (empty($details['ec']['x']) || empty($details['ec']['y'])) return ['', ''];

	$raw = "\x04"
		. str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT)
		. str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);

	$pemOut = push_pem_export($res);
	if ($pemOut === '') return ['', ''];

	setting_save('push_vapid_private', $pemOut);
	setting_save('push_vapid_public', push_b64url($raw));
	return [$pemOut, $raw];
}

/** Публичный ключ для JS (base64url) */
function push_public_key(): string {
	$keys = push_vapid_keys();
	return $keys[1] !== '' ? push_b64url($keys[1]) : '';
}

/** DER-подпись ECDSA → raw r||s (64 байта) */
function push_der_to_raw(string $der): string {
	$len = strlen($der);
	$i = 0;
	if ($len < 8 || $der[0] !== "\x30") return '';
	$i = 1;
	// длина последовательности
	$seqLen = ord($der[$i++]);
	if ($seqLen & 0x80) {
		$n = $seqLen & 0x7f;
		$i += $n;
	}
	if ($i >= $len || $der[$i] !== "\x02") return '';
	$i++;
	$rLen = ord($der[$i++]);
	$r = substr($der, $i, $rLen);
	$i += $rLen;
	if ($i >= $len || $der[$i] !== "\x02") return '';
	$i++;
	$sLen = ord($der[$i++]);
	$s = substr($der, $i, $sLen);

	$r = ltrim($r, "\0");
	$s = ltrim($s, "\0");
	if (strlen($r) > 32 || strlen($s) > 32) return '';
	return str_pad($r, 32, "\0", STR_PAD_LEFT) . str_pad($s, 32, "\0", STR_PAD_LEFT);
}

/** JWT для VAPID (ES256) */
function push_vapid_jwt(string $audience): string {
	$keys = push_vapid_keys();
	if ($keys[0] === '') return '';
	$pem = $keys[0];

	$header = push_b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_UNESCAPED_SLASHES));
	$email = trim((string)setting('email'));
	if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
		$host = (string)parse_url(site_url(), PHP_URL_HOST);
		$email = 'admin@' . ($host !== '' ? $host : 'localhost');
	}
	$payload = push_b64url(json_encode([
		'aud' => $audience,
		'exp' => time() + 43200,
		'sub' => 'mailto:' . $email,
	], JSON_UNESCAPED_SLASHES));

	$input = $header . '.' . $payload;
	$der = '';
	if (!openssl_sign($input, $der, $pem, OPENSSL_ALGO_SHA256)) return '';
	$raw = push_der_to_raw($der);
	if ($raw === '') return '';
	return $input . '.' . push_b64url($raw);
}

/** Origin из endpoint — это aud для VAPID */
function push_origin(string $endpoint): string {
	$p = parse_url($endpoint);
	if (empty($p['scheme']) || empty($p['host'])) return '';
	return $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
}

/**
 * Зашифровать полезную нагрузку для подписки (RFC 8291, aes128gcm).
 * $uaRaw — публичный ключ браузера (65 байт), $auth — 16 байт.
 * Возвращает тело запроса или '' при ошибке.
 */
function push_encrypt(string $payload, string $uaRaw, string $auth): string {
	if (strlen($uaRaw) !== 65 || strlen($auth) !== 16) return '';

	// эфемерная пара для ECDH
	$eph = push_ec_new();
	if (!$eph) return '';
	$ephDetails = openssl_pkey_get_details($eph);
	if (empty($ephDetails['ec']['x'])) return '';
	$asRaw = "\x04"
		. str_pad($ephDetails['ec']['x'], 32, "\0", STR_PAD_LEFT)
		. str_pad($ephDetails['ec']['y'], 32, "\0", STR_PAD_LEFT);

	$uaPem = push_raw_to_pem($uaRaw);
	$uaKey = $uaPem !== '' ? openssl_pkey_get_public($uaPem) : false;
	if (!$uaKey) return '';

	$shared = openssl_pkey_derive($uaKey, $eph, 32);
	if ($shared === false || strlen($shared) !== 32) return '';

	// IKM
	$prkKey = push_hkdf_extract($auth, $shared);
	$keyInfo = "WebPush: info\x00" . $uaRaw . $asRaw;
	$ikm = push_hkdf_expand($prkKey, $keyInfo, 32);

	// ключ и nonce
	$salt = random_bytes(16);
	$prk = push_hkdf_extract($salt, $ikm);
	$cek = push_hkdf_expand($prk, "Content-Encoding: aes128gcm\x00", 16);
	$nonce = push_hkdf_expand($prk, "Content-Encoding: nonce\x00", 12);

	$plain = $payload . "\x02"; // маркер последней записи
	$tag = '';
	$ct = openssl_encrypt($plain, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
	if ($ct === false) return '';

	// заголовок записи: salt | rs | idlen | as_public
	return $salt . pack('N', 4096) . chr(strlen($asRaw)) . $asRaw . $ct . $tag;
}

/** Записи подписок (только активные) */
function push_subscriptions(): array {
	try {
		return q("SELECT * FROM push_subscriptions ORDER BY id")->fetchAll();
	} catch (Throwable $e) {
		return [];
	}
}

/** Сохранить подписку. Возвращает id или 0. */
function push_sub_save(string $endpoint, string $p256dh, string $auth, int $adminId, string $ua): int {
	$endpoint = trim($endpoint);
	$p256dh = trim($p256dh);
	$auth = trim($auth);
	if ($endpoint === '' || $p256dh === '' || $auth === '') return 0;
	if (strlen($endpoint) > 2000) return 0;

	$hash = hash('sha256', $endpoint);
	$exists = q1("SELECT id FROM push_subscriptions WHERE endpoint_hash=?", [$hash]);
	if ($exists) {
		q("UPDATE push_subscriptions SET p256dh=?, auth=?, admin_id=?, user_agent=?, fails=0 WHERE id=?",
			[$p256dh, $auth, $adminId, mb_substr($ua, 0, 250, 'UTF-8'), (int)$exists['id']]);
		return (int)$exists['id'];
	}
	q("INSERT INTO push_subscriptions (endpoint_hash, endpoint, p256dh, auth, admin_id, user_agent, fails, created_at) VALUES (?,?,?,?,?,?,0,?)",
		[$hash, $endpoint, $p256dh, $auth, $adminId, mb_substr($ua, 0, 250, 'UTF-8'), now()]);
	return (int)last_id();
}

function push_sub_delete(int $id): void {
	q("DELETE FROM push_subscriptions WHERE id=?", [$id]);
}

function push_sub_delete_by_endpoint(string $endpoint): void {
	q("DELETE FROM push_subscriptions WHERE endpoint_hash=?", [hash('sha256', $endpoint)]);
}

/** Записать событие в cache/push.log (не критично для работы сайта) */
function push_log(string $line): void {
	$f = ROOT . '/cache/push.log';
	$dir = dirname($f);
	if (!is_dir($dir) || !is_writable($dir)) return;
	if (is_file($f) && @filesize($f) > 65536) @unlink($f);
	@file_put_contents($f, date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Отправить одно уведомление на подписку.
 * Возвращает ['ok'=>bool, 'status'=>int, 'error'=>string].
 */
function push_send(array $sub, array $data): array {
	$endpoint = (string)($sub['endpoint'] ?? '');
	$p256dh = push_b64url_decode((string)($sub['p256dh'] ?? ''));
	$auth = push_b64url_decode((string)($sub['auth'] ?? ''));

	if ($endpoint === '' || strlen($p256dh) !== 65 || strlen($auth) !== 16) {
		return ['ok' => false, 'status' => 0, 'error' => 'битая подписка', 'gone' => true];
	}

	$aud = push_origin($endpoint);
	$jwt = $aud !== '' ? push_vapid_jwt($aud) : '';
	if ($jwt === '') {
		return ['ok' => false, 'status' => 0, 'error' => 'не удалось подписать VAPID'];
	}

	$payload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	$body = push_encrypt((string)$payload, $p256dh, $auth);
	if ($body === '') {
		return ['ok' => false, 'status' => 0, 'error' => 'не удалось зашифровать'];
	}

	$pub = push_public_key();
	$headers = [
		'Authorization: vapid t=' . $jwt . ', k=' . $pub,
		'Content-Type: application/octet-stream',
		'Content-Encoding: aes128gcm',
		'TTL: 86400',
		'Urgency: high',
	];

	$ch = curl_init($endpoint);
	curl_setopt_array($ch, [
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 10,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_HEADER => false,
		CURLOPT_FOLLOWLOCATION => false,
	]);
	$resp = curl_exec($ch);
	$status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$err = curl_error($ch);
	curl_close($ch);

	if ($status >= 200 && $status < 300) {
		return ['ok' => true, 'status' => $status, 'error' => ''];
	}
	// 404/410 — подписка больше не существует, её надо удалить
	$gone = in_array($status, [404, 410], true);
	return [
		'ok' => false,
		'status' => $status,
		'error' => $err !== '' ? $err : ('HTTP ' . $status . ($resp ? ' ' . mb_substr((string)$resp, 0, 200, 'UTF-8') : '')),
		'gone' => $gone,
	];
}

/**
 * Разослать уведомление всем подпискам.
 * $data: ['title'=>..., 'body'=>..., 'url'=>..., 'tag'=>...]
 * Возвращает ['sent'=>int, 'failed'=>int, 'removed'=>int, 'errors'=>[...]]
 */
function push_send_all(array $data): array {
	$res = ['sent' => 0, 'failed' => 0, 'removed' => 0, 'errors' => []];
	if (!function_exists('curl_init')) {
		$res['errors'][] = 'на сервере нет расширения curl';
		return $res;
	}
	foreach (push_subscriptions() as $sub) {
		$r = push_send($sub, $data);
		if ($r['ok']) {
			$res['sent']++;
			q("UPDATE push_subscriptions SET last_ok_at=?, fails=0 WHERE id=?", [now(), (int)$sub['id']]);
			continue;
		}
		$res['failed']++;
		$res['errors'][] = ($sub['user_agent'] ?: ('#' . $sub['id'])) . ': ' . $r['error'];
		if (!empty($r['gone'])) {
			push_sub_delete((int)$sub['id']);
			$res['removed']++;
		} else {
			q("UPDATE push_subscriptions SET fails=fails+1 WHERE id=?", [(int)$sub['id']]);
		}
	}
	if ($res['failed']) push_log('send_all: ' . json_encode($res, JSON_UNESCAPED_UNICODE));
	return $res;
}

/** Включены ли уведомления */
function push_enabled(): bool {
	return setting('push_enabled', '0') === '1';
}

/**
 * Уведомить администраторов о событии. Никогда не ломает страницу:
 * отправка идёт после ответа браузеру (shutdown), ошибки только в лог.
 */
function push_notify_admins(string $title, string $body, string $url = ''): void {
	if (!push_enabled()) return;
	if (!function_exists('curl_init')) return;

	$data = ['title' => $title, 'body' => $body, 'tag' => 'opencat-' . md5($title . $body)];
	if ($url !== '') $data['url'] = $url;

	register_shutdown_function(function () use ($data): void {
		try {
			ignore_user_abort(true);
			if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
			push_send_all($data);
		} catch (Throwable $e) {
			push_log('notify: ' . $e->getMessage());
		}
	});
}
