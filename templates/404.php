<?php /* 404.php — страница не найдена */ ?>
<div class="page-404">
        <h1>404 — страница не найдена</h1>
        <p>Проверьте адрес или воспользуйтесь поиском:</p>
        <form class="search-big" action="<?= e(url('/search')) ?>" method="get">
                <input type="search" name="q" placeholder="Что ищем?" aria-label="Поиск">
                <button type="submit" class="btn btn-pri">Найти</button>
        </form>
        <p><a href="<?= e(url('/')) ?>">На главную</a> · <a href="<?= e(url('/catalog')) ?>">В каталог</a></p>
</div>
