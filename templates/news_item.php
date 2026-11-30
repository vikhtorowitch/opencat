<?php /* news_item.php — новость. Переменные: $n */ ?>
<article class="rich news-item">
        <div class="muted news-date"><?= e(substr((string)$n['published_at'], 0, 10)) ?></div>
        <h1><?= e($n['title']) ?></h1>
        <?= $n['content'] /* очищается при сохранении в админке */ ?>
        <p><a href="<?= e(url('/news')) ?>">&larr; Все новости</a></p>
</article>
