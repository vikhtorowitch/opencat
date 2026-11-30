<?php /* layout.php — общий каркас сайта. Можно свободно редактировать. Доступные данные: $CTX, $inner, $flashes */ ?>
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
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='6' fill='%232563eb'/%3E%3Ctext x='16' y='23' font-size='19' font-weight='bold' text-anchor='middle' fill='white' font-family='Arial'%3EO%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= e(url('/assets/style.css')) ?>?v=<?= (int)(@filemtime(ROOT . '/assets/style.css') ?: 1) ?>">
<?php foreach ($CTX['jsonld'] as $j): ?><script type="application/ld+json"><?= json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endforeach; ?>
<?= setting('head_code') ?>
</head>
<body>
<header class="site-header">
        <div class="wrap header-in">
                <a class="logo" href="<?= e(url('/')) ?>"><?= e(setting('site_name')) ?></a>
                <form class="search" action="<?= e(url('/search')) ?>" method="get" role="search">
                        <input type="search" name="q" placeholder="Поиск товаров" value="<?= e($_GET['q'] ?? '') ?>" aria-label="Поиск">
                        <button type="submit">Найти</button>
                </form>
                <?php $cartN = cart_count(); ?>
                <a class="cart-link" href="<?= e(url('/cart')) ?>">Корзина<?php if ($cartN): ?> <span class="cart-n"><?= $cartN ?></span><?php endif; ?></a>
        </div>
        <nav class="main-nav" aria-label="Главное меню"><div class="wrap nav-in">
                <?php foreach (menu_items() as $m): ?>
                <a href="<?= e(url($m['url'])) ?>"><?= e($m['title']) ?></a>
                <?php endforeach; ?>
                <a href="<?= e(url('/news')) ?>">Новости</a>
                <a href="<?= e(url('/contacts')) ?>">Контакты</a>
        </div></nav>
</header>
<main class="wrap main-content">
<?php foreach ($flashes as $f): ?>
<div class="flash flash-<?= e($f['t']) ?>"><?= e($f['m']) ?></div>
<?php endforeach; ?>
<?= $inner ?>
</main>
<footer class="site-footer">
        <div class="wrap footer-in">
                <div class="footer-col">
                        <strong><?= e(setting('site_name')) ?></strong>
                        <?php if (setting('phone')): ?><div>Тел.: <?= e(setting('phone')) ?></div><?php endif; ?>
                        <?php if (setting('email')): ?><div>E-mail: <?= e(setting('email')) ?></div><?php endif; ?>
                        <?php if (setting('address')): ?><div><?= e(setting('address')) ?></div><?php endif; ?>
                        <?php if (setting('worktime')): ?><div><?= e(setting('worktime')) ?></div><?php endif; ?>
                </div>
                <div class="footer-col footer-menu">
                        <?php foreach (q("SELECT title, slug FROM pages WHERE is_active=1 AND in_menu=1 ORDER BY sort, id") as $pg): ?>
                        <a href="<?= e(url('/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a>
                        <?php endforeach; ?>
                        <a href="<?= e(url('/contacts')) ?>">Контакты</a>
                </div>
                <div class="footer-col copyright">
                        © <?= date('Y') ?> <?= e(setting('site_name')) ?><br>
                        <span class="muted">Работает на OpenCat</span>
                </div>
        </div>
</footer>
</body>
</html>
