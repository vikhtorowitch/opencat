<?php
// OpenCat — service worker админки: только уведомления, без кэша страниц.
// Отдаётся через PHP, чтобы не зависеть от MIME и заголовков Apache/nginx.
require __DIR__ . '/_boot.php';

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('Service-Worker-Allowed: ' . root_base() . '/admin/');
header('X-Content-Type-Options: nosniff');

$icon = root_base() . '/assets/pwa-192.png';
?>
/* OpenCat admin service worker: только push, страницы не кэшируются */
'use strict';

var ICON = <?= json_encode($icon) ?>;
var ADMIN = <?= json_encode(root_base() . '/admin/') ?>;

self.addEventListener('install', function (e) {
	self.skipWaiting();
});

self.addEventListener('activate', function (e) {
	e.waitUntil(self.clients.claim());
});

self.addEventListener('push', function (e) {
	var data = {};
	try {
		data = e.data ? e.data.json() : {};
	} catch (err) {
		data = { body: e.data ? e.data.text() : '' };
	}
	var title = data.title || 'OpenCat';
	var opts = {
		body: data.body || '',
		icon: ICON,
		badge: ICON,
		data: { url: data.url || ADMIN },
		tag: data.tag || 'opencat',
		renotify: false
	};
	e.waitUntil(self.registration.showNotification(title, opts));
});

self.addEventListener('notificationclick', function (e) {
	e.notification.close();
	var url = (e.notification.data && e.notification.data.url) || ADMIN;
	e.waitUntil(
		self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (list) {
			for (var i = 0; i < list.length; i++) {
				if (list[i].url.indexOf(url.split('?')[0]) === 0) {
					return list[i].focus();
				}
			}
			return self.clients.openWindow(url);
		})
	);
});
