<?php /* news.php — список новостей. Переменные: $items, $page, $per, $total */ ?>
<h1>Новости</h1>
<?php if ($items): ?>
<div class="news-list">
        <?php foreach ($items as $n): ?>
        <article class="news-card">
                <h2><a href="<?= e(url('/news/' . $n['slug'])) ?>"><?= e($n['title']) ?></a></h2>
                <div class="muted news-date"><?= e(substr((string)$n['published_at'], 0, 10)) ?></div>
                <p><?= e(excerpt($n['content'], 220)) ?></p>
                <a class="more" href="<?= e(url('/news/' . $n['slug'])) ?>">Читать далее &rarr;</a>
        </article>
        <?php endforeach; ?>
</div>
<?= paginate($total, $page, $per, '/news') ?>
<?php else: ?>
<p class="muted">Новостей пока нет.</p>
<?php endif; ?>
