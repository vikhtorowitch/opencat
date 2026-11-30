// OpenCat WYSIWYG — лёгкий визуальный редактор (~20 КБ, без внешних библиотек и CDN).
// Заменяет каждую <textarea class="rte-src"> на панель кнопок и редактируемую область.
(function () {
	'use strict';

	var ALLOWED_TAGS = 'p br b strong i em u s ul ol li a img h1 h2 h3 h4 blockquote table thead tbody tr td th figure figcaption span div code pre hr sub sup small mark'.split(' ');

	// Кнопки панели: [команда, подпись, подсказка]
	var TOOLS = [
		['bold', 'Ж', 'Жирный (Ctrl+B)'],
		['italic', 'К', 'Курсив (Ctrl+I)'],
		['underline', 'Ч', 'Подчёркнутый (Ctrl+U)'],
		['strikeThrough', 'S', 'Зачёркнутый'],
		['sep'],
		['formatBlock:h2', 'H2', 'Заголовок 2'],
		['formatBlock:h3', 'H3', 'Заголовок 3'],
		['formatBlock:p', '¶', 'Обычный абзац'],
		['formatBlock:blockquote', '❝', 'Цитата'],
		['sep'],
		['insertUnorderedList', '• —', 'Маркированный список'],
		['insertOrderedList', '1.', 'Нумерованный список'],
		['sep'],
		['createLink', 'Ссылка', 'Вставить ссылку (Ctrl+K)'],
		['unlink', '×Ссылка', 'Убрать ссылку'],
		['sep'],
		['image', 'Картинка', 'Загрузить и вставить картинку'],
		['removeFormat', 'Очистить', 'Убрать форматирование в выделении'],
		['sep'],
		['html', '</>', 'Показать/скрыть HTML-код']
	];

	function findCsrf() {
		var el = document.querySelector('input[name="csrf"]');
		return el ? el.value : '';
	}

	function cleanHtml(html) {
		var d = document.createElement('div');
		d.innerHTML = html;
		var walker = document.createTreeWalker(d, NodeFilter.SHOW_ELEMENT, null);
		var nodes = [];
		while (walker.nextNode()) nodes.push(walker.currentNode);
		nodes.forEach(function (el) {
			var tag = el.tagName.toLowerCase();
			if (tag === 'script' || tag === 'style') { el.remove(); return; }
			if (ALLOWED_TAGS.indexOf(tag) === -1) {
				// разрешаем сам тег? нет — оставляем только содержимое
				while (el.firstChild) el.parentNode.insertBefore(el.firstChild, el);
				el.remove();
				return;
			}
			// чистим атрибуты
			[].slice.call(el.attributes).forEach(function (attr) {
				var n = attr.name.toLowerCase();
				var ok = (tag === 'a' && (n === 'href' || n === 'title')) ||
					(tag === 'img' && (n === 'src' || n === 'alt' || n === 'width' || n === 'height'));
				if (!ok) el.removeAttribute(attr.name);
			});
			if (tag === 'a' || tag === 'img') {
				var v = el.getAttribute('href') || el.getAttribute('src') || '';
				if (/^\s*(javascript|vbscript):/i.test(v)) el.removeAttribute(tag === 'a' ? 'href' : 'src');
			}
		});
		return d.innerHTML;
	}

	function exec(ed, cmd, val) {
		ed.focus();
		try { document.execCommand(cmd, false, val || null); } catch (e) {}
	}

	function build(textarea) {
		var wrap = document.createElement('div');
		wrap.className = 'rte';
		var bar = document.createElement('div');
		bar.className = 'rte-bar';
		var ed = document.createElement('div');
		ed.className = 'rte-ed';
		ed.contentEditable = 'true';
		ed.setAttribute('aria-label', 'Текстовый редактор');

		ed.innerHTML = textarea.value || '';
		textarea.style.display = 'none';
		textarea.parentNode.insertBefore(wrap, textarea);
		wrap.appendChild(bar);
		wrap.appendChild(ed);
		wrap.appendChild(textarea);

		// скрытое поле для загрузки картинок
		var file = document.createElement('input');
		file.type = 'file';
		file.accept = 'image/*';
		file.style.display = 'none';
		wrap.appendChild(file);

		var htmlMode = false;

		function sync() {
			if (htmlMode) textarea.value = ed.innerHTML; // HTML-режим уже синхронизирован
			textarea.value = ed.innerHTML;
		}

		ed.addEventListener('input', sync);
		ed.addEventListener('blur', sync);

		// режим HTML
		var htmlTa = document.createElement('textarea');
		htmlTa.className = 'rte-html';
		htmlTa.spellcheck = false;
		wrap.appendChild(htmlTa);

		function toggleHtml() {
			htmlMode = !htmlMode;
			if (htmlMode) {
				htmlTa.value = ed.innerHTML;
				wrap.classList.add('rte-on');
			} else {
				ed.innerHTML = htmlTa.value;
				wrap.classList.remove('rte-on');
				sync();
			}
		}

		htmlTa.addEventListener('input', function () {
			textarea.value = htmlTa.value;
		});

		// кнопки
		TOOLS.forEach(function (t) {
			if (t[0] === 'sep') {
				var sep = document.createElement('span');
				sep.className = 'rte-sep';
				bar.appendChild(sep);
				return;
			}
			var b = document.createElement('button');
			b.type = 'button';
			b.className = 'rte-btn';
			b.textContent = t[1];
			b.title = t[2];
			b.addEventListener('mousedown', function (e) { e.preventDefault(); });
			b.addEventListener('click', function () {
				var cmd = t[0];
				if (cmd === 'html') { toggleHtml(); return; }
				if (cmd === 'image') { file.click(); return; }
				if (cmd === 'createLink') {
					var url = prompt('Адрес ссылки (URL):', 'https://');
					if (url && url !== 'https://') exec(ed, 'createLink', url);
					return;
				}
				if (cmd.indexOf('formatBlock:') === 0) {
					exec(ed, 'formatBlock', '<' + cmd.split(':')[1] + '>');
					return;
				}
				exec(ed, cmd);
			});
			bar.appendChild(b);
		});

		// загрузка картинки
		file.addEventListener('change', function () {
			var f = file.files && file.files[0];
			if (!f) return;
			var fd = new FormData();
			fd.append('file', f);
			fd.append('csrf', findCsrf());
			b.textContent = '...';
			fetch('upload.php', { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d.ok) {
						exec(ed, 'insertImage', d.url);
						// ленивая загрузка для всех вставленных картинок
						ed.querySelectorAll('img').forEach(function (im) {
							im.setAttribute('loading', 'lazy');
						});
						sync();
					} else {
						alert('Ошибка загрузки: ' + (d.error || 'неизвестная'));
					}
				})
				.catch(function () { alert('Ошибка сети при загрузке картинки'); })
				.finally(function () {
					b.textContent = 'Картинка';
					file.value = '';
				});
		});

		// перетаскивание картинок в редактор
		ed.addEventListener('dragover', function (e) { e.preventDefault(); });
		ed.addEventListener('drop', function (e) {
			e.preventDefault();
			var f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
			if (f && f.type.indexOf('image/') === 0) {
				file.files = e.dataTransfer.files;
				file.dispatchEvent(new Event('change'));
			}
		});

		// чистая вставка из буфера
		ed.addEventListener('paste', function (e) {
			e.preventDefault();
			var cd = e.clipboardData || window.clipboardData;
			var html = cd && cd.getData ? cd.getData('text/html') : '';
			var text = cd && cd.getData ? cd.getData('text/plain') : '';
			if (html) {
				exec(ed, 'insertHTML', cleanHtml(html));
			} else if (text) {
				exec(ed, 'insertText', text);
			}
		});

		// горячие клавиши
		ed.addEventListener('keydown', function (e) {
			if (!(e.ctrlKey || e.metaKey)) return;
			var k = e.key.toLowerCase();
			if (k === 'k') { e.preventDefault(); var url = prompt('Адрес ссылки (URL):', 'https://'); if (url && url !== 'https://') exec(ed, 'createLink', url); }
		});
	}

	function init() {
		if (typeof document.execCommand === 'undefined') return; // браузер не поддерживает — остаётся textarea
		document.querySelectorAll('textarea.rte-src').forEach(build);
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})();
