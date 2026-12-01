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
})();
