<?php /* 404.php — страница не найдена */ ?>
<div class="wrap">
<div class="notfound">
	<div class="notfound-code">404</div>
	<h1>Страница не найдена</h1>
	<p>Возможно, изделие переехало в другой раздел. Проверьте адрес или найдите нужное поиском.</p>
	<form class="search" action="<?= e(url('/search')) ?>" method="get">
		<input type="search" name="q" placeholder="Что ищем?" aria-label="Поиск">
		<button type="submit" class="btn btn-solid">Найти</button>
	</form>
	<div class="notfound-links">
		<a class="btn btn-line" href="<?= e(url('/')) ?>">На главную</a>
		<a class="btn btn-line" href="<?= e(url('/catalog')) ?>">В каталог</a>
	</div>
</div>
</div>
