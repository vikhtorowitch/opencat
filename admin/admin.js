// OpenCat — вспомогательные скрипты админки
(function () {
	'use strict';

	// Автозаполнение ЧПУ (slug) из названия: транслитерация
	var MAP = {
		'а':'a','б':'b','в':'v','г':'g','д':'d','е':'e','ё':'e','ж':'zh','з':'z','и':'i','й':'y',
		'к':'k','л':'l','м':'m','н':'n','о':'o','п':'p','р':'r','с':'s','т':'t','у':'u','ф':'f',
		'х':'h','ц':'ts','ч':'ch','ш':'sh','щ':'sch','ъ':'','ы':'y','ь':'','э':'e','ю':'yu','я':'ya',
		'і':'i','ї':'i','є':'e','ґ':'g'
	};

	function translit(s) {
		s = s.toLowerCase();
		var out = '';
		for (var i = 0; i < s.length; i++) {
			var ch = s[i];
			out += (ch in MAP) ? MAP[ch] : ch;
		}
		return out.replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').replace(/-{2,}/g, '-');
	}

	document.querySelectorAll('input[data-slug-from]').forEach(function (slugInput) {
		var from = document.querySelector('input[name="' + slugInput.getAttribute('data-slug-from') + '"]');
		if (!from) return;
		from.addEventListener('input', function () {
			// заполняем slug только если пользователь не ввёл своё значение
			if (!slugInput.dataset.touched) slugInput.value = translit(from.value);
		});
		slugInput.addEventListener('input', function () {
			slugInput.dataset.touched = slugInput.value ? '1' : '';
		});
	});

	// Подтверждение удаления (если не указан onsubmit)
	document.querySelectorAll('form').forEach(function (f) {
		if (f.querySelector('button.btn-danger') && !f.getAttribute('onsubmit')) {
			f.addEventListener('submit', function (e) {
				if (!confirm('Точно удалить? Действие необратимо.')) e.preventDefault();
			});
		}
	});

	// Просмотр выбранной картинки в поле загрузки
	document.querySelectorAll('input[type=file]').forEach(function (inp) {
		inp.addEventListener('change', function () {
			var f = inp.files && inp.files[0];
			if (!f) return;
			var url = URL.createObjectURL(f);
			var img = new Image();
			img.src = url;
			img.style.cssText = 'max-width:180px;max-height:120px;display:block;margin-top:6px;border-radius:6px;';
			var next = inp.nextElementSibling;
			if (next && next.classList && next.classList.contains('preview')) next.remove();
			img.className = 'preview';
			inp.parentNode.insertBefore(img, inp.nextSibling);
		});
	});

	// Характеристики товара: показываем набор параметров выбранного раздела
	document.querySelectorAll('select[name="category_id"]').forEach(function (sel) {
		function syncParams() {
			document.querySelectorAll('[data-param-group]').forEach(function (g) {
				g.style.display = g.getAttribute('data-param-group') === sel.value ? '' : 'none';
			});
		}
		sel.addEventListener('change', syncParams);
		syncParams();
	});

	// Параметры: показываем поле единиц/вариантов в зависимости от типа
	document.querySelectorAll('select[name="type"]').forEach(function (sel) {
		function syncType() {
			document.querySelectorAll('[data-type-only]').forEach(function (el) {
				var types = el.getAttribute('data-type-only').split(' ');
				el.style.display = types.indexOf(sel.value) !== -1 ? '' : 'none';
			});
		}
		sel.addEventListener('change', syncType);
		syncType();
	});

	// Перетаскивание строк: изменение порядка разделов и товаров
	document.querySelectorAll('table[data-sortable]').forEach(function (table) {
		var kind = table.getAttribute('data-sortable');
		var csrf = table.getAttribute('data-csrf') || '';
		var dragRow = null;

		function clearMarks() {
			table.querySelectorAll('.drop-before, .drop-after').forEach(function (el) {
				el.classList.remove('drop-before', 'drop-after');
			});
		}

		table.querySelectorAll('tbody tr[data-sort-id]').forEach(function (row) {
			row.setAttribute('draggable', 'true');
			row.classList.add('sortable-row');
			row.addEventListener('dragstart', function (e) {
				dragRow = row;
				row.classList.add('dragging');
				if (e.dataTransfer) {
					e.dataTransfer.effectAllowed = 'move';
					try { e.dataTransfer.setData('text/plain', row.getAttribute('data-sort-id')); } catch (err) {}
				}
			});
			row.addEventListener('dragend', function () {
				row.classList.remove('dragging');
				clearMarks();
				dragRow = null;
			});
		});

		table.addEventListener('dragover', function (e) {
			var row = e.target.closest ? e.target.closest('tr[data-sort-id]') : null;
			if (!dragRow || !row || row === dragRow) return;
			if (row.getAttribute('data-sort-scope') !== dragRow.getAttribute('data-sort-scope')) return;
			e.preventDefault();
			if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
			clearMarks();
			var rect = row.getBoundingClientRect();
			row.classList.add((e.clientY - rect.top) > rect.height / 2 ? 'drop-after' : 'drop-before');
		});

		table.addEventListener('dragleave', function (e) {
			if (e.target === table) clearMarks();
		});

		table.addEventListener('drop', function (e) {
			var row = e.target.closest ? e.target.closest('tr[data-sort-id]') : null;
			if (!dragRow || !row || row === dragRow) return;
			if (row.getAttribute('data-sort-scope') !== dragRow.getAttribute('data-sort-scope')) return;
			e.preventDefault();

			var rect = row.getBoundingClientRect();
			var where = (e.clientY - rect.top) > rect.height / 2 ? 'after' : 'before';

			var fd = new FormData();
			fd.append('csrf', csrf);
			fd.append('a', 'reorder');
			fd.append('kind', kind);
			fd.append('id', dragRow.getAttribute('data-sort-id'));
			fd.append('target', row.getAttribute('data-sort-id'));
			fd.append('where', where);

			clearMarks();
			fetch('catalog.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (d && d.ok) location.reload();
					else alert('Не удалось изменить порядок');
				})
				.catch(function () { alert('Ошибка сети при сохранении порядка'); });
		});
	});
})();
