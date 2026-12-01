<?php /* page.php — обычная страница (светлая тема). Переменные: $pg */ ?>
<article class="rich page-content">
	<h1><?= e($pg['title']) ?></h1>
	<?= $pg['content'] /* очищается при сохранении в админке */ ?>
</article>
