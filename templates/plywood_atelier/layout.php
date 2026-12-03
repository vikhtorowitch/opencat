<?php /* layout.php — общий каркас. Доступны: $CTX, $inner, $flashes */ ?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($CTX['title']) ?></title>
<?php if ($CTX['desc']): ?><meta name="description" content="<?= e($CTX['desc']) ?>"><?php endif; ?>
<?php if (!empty($CTX['robots'])): ?><meta name="robots" content="<?= e($CTX['robots']) ?>"><?php endif; ?>
<?php if (!empty($CTX['canonical'])): ?><link rel="canonical" href="<?= e($CTX['canonical']) ?>"><?php endif; ?>
<meta property="og:site_name" content="<?= e(setting('site_name')) ?>">
<meta property="og:title" content="<?= e($CTX['title']) ?>">
<?php if ($CTX['desc']): ?><meta property="og:description" content="<?= e($CTX['desc']) ?>"><?php endif; ?>
<meta property="og:type" content="<?= e($CTX['og_type']) ?>">
<?php if (!empty($CTX['canonical'])): ?><meta property="og:url" content="<?= e($CTX['canonical']) ?>"><?php endif; ?>
<?php if ($CTX['og_image']): ?><meta property="og:image" content="<?= e($CTX['og_image']) ?>"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#f6f2ea">
<link rel="icon" href="<?= e(favicon_url()) ?>" type="<?= e(favicon_mime(favicon_path())) ?>">
<?php $appleIcon = favicon_apple_url(); if ($appleIcon !== ''): ?><link rel="apple-touch-icon" href="<?= e($appleIcon) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(theme_css_url()) ?>">
<?php foreach ($CTX['jsonld'] as $j): ?><script type="application/ld+json"><?= json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endforeach; ?>
<?= setting('head_code') ?>
</head>
<body>
<a class="skip" href="#content">Перейти к содержимому</a>

<header class="hdr">
	<input type="checkbox" id="nav-toggle" class="nav-toggle" aria-label="Открыть меню">
	<div class="wrap hdr-in">
		<a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e(setting('site_name')) ?> — на главную">
			<img class="brand-logo" src="<?= e(url('/assets/logo-site.png')) ?>" alt="" width="36" height="36">
			<span class="brand-text">
				<span class="brand-name"><?= e(setting('site_name', 'Фанерные ящики')) ?></span>
				<span class="brand-tag">мастерская фанерных ящиков</span>
			</span>
		</a>

		<nav class="nav" aria-label="Основное меню">
			<div class="nav-drop">
				<a href="<?= e(url('/catalog')) ?>">Каталог<span class="nav-caret" aria-hidden="true"></span></a>
				<div class="nav-menu">
					<a class="nav-menu-all" href="<?= e(url('/catalog')) ?>">Все изделия</a>
					<?php foreach (catalog_menu_items() as $m): ?>
					<a href="<?= e(url($m['url'])) ?>"><?= e($m['title']) ?></a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php foreach (q("SELECT title, slug FROM pages WHERE is_active=1 AND in_menu=1 ORDER BY sort, id") as $pg): ?>
			<a href="<?= e(url('/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a>
			<?php endforeach; ?>
			<a href="<?= e(url('/news')) ?>">Журнал</a>
			<a href="<?= e(url('/contacts')) ?>">Контакты</a>
		</nav>

		<div class="hdr-side">
			<?php if (setting('phone')): ?>
			<div class="hdr-phone">
				<a class="hdr-tel" href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a>
				<a class="hdr-call" href="<?= e(url('/callback')) ?>">Заказать звонок</a>
			</div>
			<?php endif; ?>
			<?php $cartN = cart_count(); ?>
			<a class="hdr-cart" href="<?= e(url('/cart')) ?>">Корзина<?php if ($cartN): ?><span class="hdr-cart-n"><?= (int)$cartN ?></span><?php endif; ?></a>

			<label for="nav-toggle" class="nav-burger" aria-hidden="true"><span></span><span></span><span></span></label>
		</div>
	</div>

	<div class="nav-mobile">
		<div class="wrap">
			<a class="nav-mobile-all" href="<?= e(url('/catalog')) ?>">Каталог — все изделия</a>
			<?php foreach (catalog_menu_items() as $m): ?>
			<a href="<?= e(url($m['url'])) ?>"><?= e($m['title']) ?></a>
			<?php endforeach; ?>
			<?php foreach (q("SELECT title, slug FROM pages WHERE is_active=1 ORDER BY sort, id") as $pg): ?>
			<a href="<?= e(url('/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a>
			<?php endforeach; ?>
			<a href="<?= e(url('/news')) ?>">Журнал</a>
			<a href="<?= e(url('/contacts')) ?>">Контакты</a>
			<a href="<?= e(url('/callback')) ?>">Заказать звонок</a>
			<?php if (setting('phone')): ?><a class="nav-mobile-tel" href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a><?php endif; ?>
		</div>
	</div>
</header>

<main id="content" class="main">
	<div class="wrap">
	<?php foreach ($flashes as $f): ?>
	<div class="flash flash-<?= e($f['t']) ?>"><?= e($f['m']) ?></div>
	<?php endforeach; ?>
	</div>
	<?= $inner ?>
</main>

<footer class="ftr">
	<div class="wrap ftr-top">
		<div class="ftr-about">
			<div class="ftr-name"><?= e(setting('site_name', 'Фанерные ящики')) ?></div>
			<p class="ftr-note">Проектируем и собираем ящики, корзины и упаковку из фанеры. Работаем с частными заказами и оптовыми партиями.</p>
			<div class="ftr-contacts">
				<?php if (setting('phone')): ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', setting('phone'))) ?>"><?= e(setting('phone')) ?></a><?php endif; ?>
				<?php if (setting('email')): ?><a href="mailto:<?= e(setting('email')) ?>"><?= e(setting('email')) ?></a><?php endif; ?>
				<?php if (setting('address')): ?><span><?= e(setting('address')) ?></span><?php endif; ?>
				<?php if (setting('worktime')): ?><span><?= e(setting('worktime')) ?></span><?php endif; ?>
			</div>
		</div>

		<nav class="ftr-col" aria-label="Каталог">
			<div class="ftr-title">Каталог</div>
			<?php foreach (categories_tree()['root'] as $rid): $rc = cat_by($rid); if (!$rc) continue; ?>
			<a href="<?= e(url(cat_url($rc))) ?>"><?= e($rc['title']) ?></a>
			<?php endforeach; ?>
			<a href="<?= e(url('/catalog')) ?>">Все изделия</a>
		</nav>

		<nav class="ftr-col" aria-label="Компания">
			<div class="ftr-title">Компания</div>
			<?php foreach (q("SELECT title, slug FROM pages WHERE is_active=1 ORDER BY sort, id") as $pg): ?>
			<a href="<?= e(url('/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a>
			<?php endforeach; ?>
			<a href="<?= e(url('/news')) ?>">Журнал</a>
			<a href="<?= e(url('/contacts')) ?>">Контакты</a>
		</nav>
	</div>

	<div class="wrap ftr-bot">
		<span>© <?= date('Y') ?> <?= e(setting('site_name')) ?></span>
		<span class="ftr-cms">Работает на <a href="https://github.com/vikhtorowitch/opencat" target="_blank" rel="noopener">OpenCat</a></span>
	</div>
</footer>
</body>
</html>
