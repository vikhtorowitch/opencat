<?php
// OpenCat — отправка почты: заголовки MIME, кодирование темы, SMTP и журнал.
//
// Почему не голый mail(): на shared-хостинге письмо с кириллической темой без
// MIME-кодирования и без конверт-отправителя часто отбивается сервером или
// уходит в спам. Здесь тема кодируется, ставится Content-Type: UTF-8,
// From/Reply-To и конверт-отправитель (-f), а каждая попытка пишется в журнал.

/** Настройки почты с разумными значениями по умолчанию */
function mail_conf(): array {
	$transport = setting('mail_transport', 'mail') === 'smtp' ? 'smtp' : 'mail';
	return [
		'transport' => $transport,
		'host' => trim(setting('smtp_host')),
		'port' => (int)setting('smtp_port', '587') ?: 587,
		'user' => trim(setting('smtp_user')),
		'pass' => (string)setting('smtp_pass'),
		'secure' => in_array(setting('smtp_secure'), ['tls', 'ssl'], true) ? setting('smtp_secure') : '',
		'from' => trim(setting('mail_from')),
		'from_name' => trim(setting('site_name')),
		'timeout' => 15,
	];
}

/** Домен сайта без схемы и пути — для адреса отправителя */
function mail_domain(): string {
	$host = (string)parse_url(site_url(), PHP_URL_HOST);
	if ($host === '') {
		$host = preg_replace('#^https?://#', '', site_url());
		$host = explode('/', $host)[0];
	}
	$host = preg_replace('/[^A-Za-z0-9.\-]/', '', $host);
	return $host !== '' ? $host : 'localhost';
}

/** Адрес отправителя: из настроек или no-reply@домен сайта */
function mail_from_address(): string {
	$c = mail_conf();
	if ($c['from'] !== '' && filter_var($c['from'], FILTER_VALIDATE_EMAIL)) return $c['from'];
	return 'no-reply@' . mail_domain();
}

/** Убрать переводы строк из значений заголовков (защита от инъекции) */
function mail_header_safe(string $v): string {
	return trim(preg_replace('/[\r\n]+/', ' ', $v));
}

/** Тема письма: MIME-кодирование для кириллицы (RFC 2047) */
function mail_encode_subject(string $subject): string {
	$subject = mail_header_safe($subject);
	if ($subject === '') return 'OpenCat';
	// чистый ASCII можно оставить как есть
	if (!preg_match('/[\x80-\xFF]/', $subject)) return $subject;
	if (function_exists('mb_encode_mimeheader')) {
		return mb_encode_mimeheader($subject, 'UTF-8', 'B', "\r\n");
	}
	return '=?UTF-8?B?' . base64_encode($subject) . '?=';
}

/** Имя отправителя в заголовке From — с кодированием, если не ASCII */
function mail_encode_name(string $name): string {
	$name = mail_header_safe($name);
	if ($name === '') return '';
	return preg_match('/[\x80-\xFF]/', $name)
		? '=?UTF-8?B?' . base64_encode($name) . '?='
		: $name;
}

/** Заголовки письма */
function mail_build_headers(string $to, string $subject, array $opt = []): array {
	$from = $opt['from'] ?? mail_from_address();
	$fromName = mail_encode_name((string)($opt['from_name'] ?? mail_conf()['from_name']));
	$replyTo = (string)($opt['reply_to'] ?? '');

	$headers = [
		'Date: ' . date('r'),
		'From: ' . ($fromName !== '' ? $fromName . ' <' . $from . '>' : $from),
		// адрес получателя проверяем: невалидный не попадает в заголовок вовсе
		'To: <' . (filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : $from) . '>',
		'Subject: ' . mail_encode_subject($subject),
		'MIME-Version: 1.0',
		'Content-Type: text/plain; charset=UTF-8',
		'Content-Transfer-Encoding: 8bit',
		'X-Mailer: OpenCat',
	];
	if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
		$headers[] = 'Reply-To: ' . mail_header_safe($replyTo);
	}
	if (!empty($opt['message_id'])) {
		$headers[] = 'Message-ID: <' . mail_header_safe((string)$opt['message_id']) . '>';
	}
	return $headers;
}

/**
 * Отправить письмо. Возвращает ['ok' => bool, 'error' => string, 'transport' => string].
 * $opt: reply_to, from, from_name, message_id, context (для журнала).
 */
function mail_send(string $to, string $subject, string $body, array $opt = []): array {
	$to = mail_header_safe($to);
	$res = ['ok' => false, 'error' => '', 'transport' => mail_conf()['transport']];

	if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
		$res['error'] = 'Некорректный адрес получателя: ' . $to;
		mail_log($to, $subject, $res, $opt);
		return $res;
	}

	// тело: нормализуем переводы строк
	$body = str_replace(["\r\n", "\r"], "\n", $body);
	$body = str_replace("\n", "\r\n", $body);
	$headers = mail_build_headers($to, $subject, $opt);

	if (mail_conf()['transport'] === 'smtp') {
		$res = mail_send_smtp($to, $headers, $body, $opt);
	} else {
		$res = mail_send_php($to, $headers, $body, $opt);
	}
	$res['transport'] = mail_conf()['transport'];
	mail_log($to, $subject, $res, $opt);
	return $res;
}

/** Отправка через mail() с конверт-отправителем */
function mail_send_php(string $to, array $headers, string $body, array $opt): array {
	$out = ['ok' => false, 'error' => ''];
	if (!function_exists('mail')) {
		$out['error'] = 'Функция mail() недоступна на сервере';
		return $out;
	}
	$subject = '';
	$rest = [];
	foreach ($headers as $h) {
		if (stripos($h, 'Subject: ') === 0) { $subject = substr($h, 9); continue; }
		$rest[] = $h;
	}
	$from = mail_from_address();
	// -f задаёт конверт-отправителя: без него многие хостинги отбивают письмо
	$params = '-f' . $from;
	$ok = @mail($to, $subject, $body, implode("\r\n", $rest), $params);
	if (!$ok) {
		$err = error_get_last();
		$out['error'] = 'mail() вернула ошибку' . ($err ? ': ' . $err['message'] : ' (проверьте sendmail на хостинге)');
		return $out;
	}
	// mail() вернула true — значит письмо передано локальному sendmail.
	// Это НЕ гарантия доставки: очередь может отбить его позже (SPF/DKIM, лимиты,
	// отсутствующий MX). Поэтому помечаем как «принято», а не «доставлено».
	$out['ok'] = true;
	$out['queued'] = true;
	return $out;
}

/** Чтение строки ответа SMTP; многострочные ответы «250-...» собираются */
function smtp_read($fp, int $timeout = 15): array {
	$lines = [];
	stream_set_timeout($fp, $timeout);
	while (($line = fgets($fp, 2048)) !== false) {
		$lines[] = rtrim($line, "\r\n");
		// «250-текст» — продолжение, «250 текст» — конец
		if (strlen($line) < 4 || $line[3] !== '-') break;
	}
	$code = 0;
	if ($lines) $code = (int)substr($lines[0], 0, 3);
	return [$code, implode("\n", $lines)];
}

/** Отправка одной команды и проверка кода */
function smtp_cmd($fp, string $cmd, array $expect, array &$log): array {
	fwrite($fp, $cmd . "\r\n");
	[$code, $text] = smtp_read($fp);
	$log[] = 'C: ' . (preg_match('/^AUTH/i', $cmd) ? 'AUTH ***' : $cmd);
	$log[] = 'S: ' . $text;
	return [in_array($code, $expect, true), $code, $text];
}

/** Отправка через SMTP (без внешних библиотек) */
function mail_send_smtp(string $to, array $headers, string $body, array $opt): array {
	$c = mail_conf();
	$out = ['ok' => false, 'error' => ''];
	$log = [];

	if ($c['host'] === '') { $out['error'] = 'Не задан SMTP-сервер'; return $out; }
	if (!function_exists('stream_socket_client')) {
		$out['error'] = 'На сервере нет stream_socket_client — SMTP недоступен';
		return $out;
	}

	$scheme = $c['secure'] === 'ssl' ? 'ssl://' : '';
	$target = $scheme . $c['host'] . ':' . $c['port'];
	$ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'allow_self_signed' => false]]);
	$fp = @stream_socket_client($target, $errno, $errstr, $c['timeout'], STREAM_CLIENT_CONNECT, $ctx);
	if (!$fp) {
		$out['error'] = 'Не удалось подключиться к ' . $target . ': ' . ($errstr !== '' ? $errstr : 'ошибка ' . $errno);
		return $out;
	}
	stream_set_timeout($fp, $c['timeout']);

	[$code, $text] = smtp_read($fp);
	$log[] = 'S: ' . $text;
	if ($code !== 220) {
		$out['error'] = 'SMTP не готов к работе: ' . $text;
		fclose($fp);
		return $out;
	}

	$hostname = mail_domain();
	[$ok, , $text] = smtp_cmd($fp, 'EHLO ' . $hostname, [250], $log);
	if (!$ok) {
		[$ok, , $text] = smtp_cmd($fp, 'HELO ' . $hostname, [250], $log);
		if (!$ok) { $out['error'] = 'EHLO/HELO отклонён: ' . $text; fclose($fp); return $out; }
	}

	// STARTTLS, если выбран tls
	if ($c['secure'] === 'tls') {
		[$ok, , $text] = smtp_cmd($fp, 'STARTTLS', [220], $log);
		if (!$ok) { $out['error'] = 'STARTTLS отклонён: ' . $text; fclose($fp); return $out; }
		$crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
		if (!$crypto) { $out['error'] = 'Не удалось включить TLS'; fclose($fp); return $out; }
		[$ok, , $text] = smtp_cmd($fp, 'EHLO ' . $hostname, [250], $log);
		if (!$ok) { $out['error'] = 'EHLO после TLS отклонён: ' . $text; fclose($fp); return $out; }
	}

	// авторизация
	if ($c['user'] !== '') {
		[$ok, , $text] = smtp_cmd($fp, 'AUTH LOGIN', [334], $log);
		if (!$ok) { $out['error'] = 'Сервер не принял AUTH LOGIN: ' . $text; fclose($fp); return $out; }
		[$ok, , $text] = smtp_cmd($fp, base64_encode($c['user']), [334], $log);
		if (!$ok) { $out['error'] = 'Логин отклонён: ' . $text; fclose($fp); return $out; }
		[$ok, , $text] = smtp_cmd($fp, base64_encode($c['pass']), [235], $log);
		if (!$ok) { $out['error'] = 'Пароль отклонён: ' . $text; fclose($fp); return $out; }
	}

	$from = mail_from_address();
	[$ok, , $text] = smtp_cmd($fp, 'MAIL FROM:<' . $from . '>', [250], $log);
	if (!$ok) { $out['error'] = 'MAIL FROM отклонён: ' . $text; fclose($fp); return $out; }
	[$ok, , $text] = smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251], $log);
	if (!$ok) { $out['error'] = 'RCPT TO отклонён: ' . $text; fclose($fp); return $out; }
	[$ok, , $text] = smtp_cmd($fp, 'DATA', [354], $log);
	if (!$ok) { $out['error'] = 'DATA отклонён: ' . $text; fclose($fp); return $out; }

	// заголовки + пустая строка + тело; строки, начинающиеся с точки, экранируем
	$data = implode("\r\n", $headers) . "\r\n\r\n" . $body;
	$data = preg_replace('/^\./m', '..', $data);
	fwrite($fp, $data . "\r\n.\r\n");
	[$code, $text] = smtp_read($fp);
	$log[] = 'S: ' . $text;
	if ($code !== 250) {
		$out['error'] = 'Письмо не принято: ' . $text;
		fclose($fp);
		return $out;
	}

	@fwrite($fp, "QUIT\r\n");
	@fclose($fp);
	$out['ok'] = true;
	$out['log'] = $log;
	return $out;
}

/** Записать попытку отправки в cache/mail.log (последние ~200 КБ) */
function mail_log(string $to, string $subject, array $res, array $opt = []): void {
	$dir = ROOT . '/cache';
	if (!is_dir($dir)) @mkdir($dir, 0755, true);
	$f = $dir . '/mail.log';
	// mail() лишь передаёт письмо sendmail — доставка не гарантирована
	$status = !empty($res['ok'])
		? (!empty($res['queued']) ? 'ПЕРЕДАНО sendmail (доставка не гарантирована)' : 'OK')
		: 'ОШИБКА';
	$line = date('Y-m-d H:i:s')
		. ' | ' . ($res['transport'] ?? '?')
		. ' | ' . $status
		. ' | to=' . $to
		. ' | ' . mb_substr(mail_header_safe($subject), 0, 120)
		. (($opt['context'] ?? '') !== '' ? ' | ' . $opt['context'] : '')
		. (($res['error'] ?? '') !== '' ? ' | ' . $res['error'] : '')
		. "\n";
	@file_put_contents($f, $line, FILE_APPEND | LOCK_EX);
	if (is_file($f) && filesize($f) > 200 * 1024) {
		@file_put_contents($f, mb_substr((string)@file_get_contents($f), -100 * 1024));
	}
}

/**
 * Проверить SMTP-соединение по текущим настройкам: подключение, приветствие,
 * EHLO, STARTTLS и авторизация. Письмо не отправляется.
 * Возвращает ['ok' => bool, 'lines' => [...]].
 */
function mail_smtp_probe(): array {
	$c = mail_conf();
	$out = ['ok' => false, 'lines' => []];
	if ($c['host'] === '') {
		$out['lines'][] = 'Не задан SMTP-сервер — укажите его в настройках выше и сохраните.';
		return $out;
	}
	if (!function_exists('stream_socket_client')) {
		$out['lines'][] = 'На сервере нет stream_socket_client — SMTP недоступен, используйте mail().';
		return $out;
	}

	$scheme = $c['secure'] === 'ssl' ? 'ssl://' : '';
	$target = $scheme . $c['host'] . ':' . $c['port'];
	$out['lines'][] = 'Подключаюсь к ' . $target . '…';

	$ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
	$fp = @stream_socket_client($target, $errno, $errstr, $c['timeout'], STREAM_CLIENT_CONNECT, $ctx);
	if (!$fp) {
		$out['lines'][] = 'ОШИБКА: не удалось подключиться — ' . ($errstr !== '' ? $errstr : 'код ' . $errno)
			. '. Проверьте хост/порт и что исходящие соединения не закрыты хостингом.';
		return $out;
	}
	stream_set_timeout($fp, $c['timeout']);
	[$code, $text] = smtp_read($fp);
	$out['lines'][] = 'Сервер: ' . $text;
	if ($code !== 220) {
		$out['lines'][] = 'ОШИБКА: сервер не поприветствовал (код ' . $code . ').';
		fclose($fp);
		return $out;
	}

	$host = mail_domain();
	$log = [];
	[$ok, , $text] = smtp_cmd($fp, 'EHLO ' . $host, [250], $log);
	$out['lines'][] = 'EHLO: ' . $text;
	if (!$ok) {
		$out['lines'][] = 'ОШИБКА: сервер отклонил EHLO.';
		fclose($fp);
		return $out;
	}

	if ($c['secure'] === 'tls') {
		[$ok, , $text] = smtp_cmd($fp, 'STARTTLS', [220], $log);
		$out['lines'][] = 'STARTTLS: ' . $text;
		if (!$ok) {
			$out['lines'][] = 'ОШИБКА: STARTTLS не поддержан. Попробуйте порт 465 с шифрованием SSL.';
			fclose($fp);
			return $out;
		}
		$crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
		if (!$crypto) {
			$out['lines'][] = 'ОШИБКА: не удалось включить TLS.';
			fclose($fp);
			return $out;
		}
		[$ok, , $text] = smtp_cmd($fp, 'EHLO ' . $host, [250], $log);
		$out['lines'][] = 'TLS включён, EHLO: ' . ($ok ? 'ок' : $text);
		if (!$ok) { fclose($fp); return $out; }
	}

	if ($c['user'] !== '') {
		[$ok, , $text] = smtp_cmd($fp, 'AUTH LOGIN', [334], $log);
		if (!$ok) {
			$out['lines'][] = 'ОШИБКА: сервер не принял AUTH LOGIN: ' . $text;
			fclose($fp);
			return $out;
		}
		smtp_cmd($fp, base64_encode($c['user']), [334], $log);
		[$ok, , $text] = smtp_cmd($fp, base64_encode($c['pass']), [235], $log);
		$out['lines'][] = $ok ? 'Авторизация: успешно' : 'ОШИБКА авторизации: ' . $text;
		if (!$ok) { fclose($fp); return $out; }
	} else {
		$out['lines'][] = 'Авторизация не настроена (логин пуст) — сервер должен разрешать отправку без неё.';
	}

	@fwrite($fp, "QUIT\r\n");
	@fclose($fp);
	$out['lines'][] = 'Соединение и авторизация работают. Теперь отправьте тестовое письмо.';
	$out['ok'] = true;
	return $out;
}

/** Последние записи журнала почты (новые первыми) */
function mail_log_tail(int $lines = 15): array {
	$f = ROOT . '/cache/mail.log';
	if (!is_file($f)) return [];
	$rows = array_values(array_filter(explode("\n", (string)@file_get_contents($f))));
	return array_slice(array_reverse($rows), 0, $lines);
}

/** Диагностика почты для админки */
function mail_diagnostics(): array {
	$c = mail_conf();
	$out = [];
	$out[] = ['Способ отправки', $c['transport'] === 'smtp' ? 'SMTP' : 'mail() сервера', true];
	$out[] = ['Адрес отправителя', mail_from_address(), true];
	$out[] = ['Получатель уведомлений', setting('notify_email', setting('email')) ?: 'не задан', (bool)(setting('notify_email', setting('email')))];
	$out[] = ['Функция mail()', function_exists('mail') ? 'есть' : 'НЕТ', function_exists('mail')];
	if (function_exists('ini_get')) {
		$sp = (string)ini_get('sendmail_path');
		$out[] = ['sendmail_path', $sp !== '' ? $sp : 'не задан (по умолчанию)', true];
	}
	if ($c['transport'] === 'smtp') {
		$out[] = ['SMTP-сервер', $c['host'] . ':' . $c['port'] . ($c['secure'] !== '' ? ' (' . strtoupper($c['secure']) . ')' : ''), $c['host'] !== ''];
		$out[] = ['SMTP-логин', $c['user'] !== '' ? $c['user'] : 'без авторизации', true];
		$out[] = ['stream_socket_client', function_exists('stream_socket_client') ? 'есть' : 'НЕТ', function_exists('stream_socket_client')];
	}
	return $out;
}
