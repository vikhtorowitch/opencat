<?php /* news_item.php — новость. Переменные: $n */ ?>
<article class="news-item">
	<a class="news-back" href="<?= e(url('/news')) ?>">&larr; Все записи</a>
	<div class="news-date"><?= e(substr((string)$n['published_at'], 0, 10)) ?></div>
	<h1><?= e($n['title']) ?></h1>
	<div class="prose">
		<?= $n['content'] /* очищается при сохранении в админке */ ?>
	</div>
</article>
