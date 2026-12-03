<?php /* page.php — обычная страница. Переменные: $pg */ ?>
<div class="wrap">
<header class="page-head">
	<p class="eyebrow">Компания</p>
	<h1><?= e($pg['title']) ?></h1>
</header>

<article class="prose">
	<?= $pg['content'] /* очищается при сохранении в админке */ ?>
</article>
</div>
