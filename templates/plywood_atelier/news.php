<?php /* news.php — список новостей. Переменные: $items, $page, $per, $total */ ?>
<div class="wrap">
<header class="page-head">
	<p class="eyebrow">Журнал</p>
	<h1>Заметки и новости</h1>
	<p class="page-head-desc">Что происходит в мастерской: новые модели, материалы, отгрузки.</p>
</header>

<?php if ($items): ?>
<div class="news-list">
	<?php foreach ($items as $n): ?>
	<article class="news-card">
		<div class="news-date"><?= e(substr((string)$n['published_at'], 0, 10)) ?></div>
		<div class="news-body">
			<h2><a href="<?= e(url('/news/' . $n['slug'])) ?>"><?= e($n['title']) ?></a></h2>
			<p><?= e(excerpt($n['content'], 220)) ?></p>
			<a class="link-arrow" href="<?= e(url('/news/' . $n['slug'])) ?>">Читать</a>
		</div>
	</article>
	<?php endforeach; ?>
</div>
<?= paginate($total, $page, $per, '/news') ?>
<?php else: ?>
<p class="empty">Пока пусто. Скоро расскажем о новых изделиях.</p>
<?php endif; ?>
</div>
