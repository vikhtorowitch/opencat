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
<link rel="icon" href="<?= e(favicon_url()) ?>" type="<?= e(favicon_mime(favicon_path())) ?>">
<?php $appleIcon = favicon_apple_url(); if ($appleIcon !== ''): ?><link rel="apple-touch-icon" href="<?= e($appleIcon) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(url('/assets/style.css')) ?>?v=<?= (int)(@filemtime(ROOT . '/assets/style.css') ?: 1) ?>">
<?php foreach ($CTX['jsonld'] as $j): ?><script type="application/ld+json"><?= json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php endforeach; ?>
<?= setting('head_code') ?>
</head>
<body>
<header class="site-header">
        <div class="wrap header-in">
                <a class="logo" href="<?= e(url('/')) ?>">
                        <img src="<?= e(url('/assets/logo-site.png')) ?>" alt="" width="62" height="62">
                        <span class="logo-text">
                                <?php $sn = trim(setting('site_name', 'Ящики из фанеры оптом')); $sp = preg_split('/\s+/u', $sn); ?>
                                <?php if (count($sp) >= 4): ?>
                                        <span><?= e($sp[0]) ?></span>
                                        <span><?= e($sp[1] . ' ' . $sp[2]) ?></span>
                                        <span class="lg-last"><?= e(implode(' ', array_slice($sp, 3))) ?></span>
                                <?php else: ?>
                                        <span><?= e($sn) ?></span>
                                <?php endif; ?>
                        </span>
                </a>
                <nav class="header-nav" aria-label="Верхнее меню">
                        <div class="nav-drop">
                                <a href="<?= e(url('/catalog')) ?>">Каталог</a>
                                <div class="nav-drop-menu">
                                        <?php foreach (menu_items() as $m): ?>
                                        <a href="<?= e(url($m['url'])) ?>"><?= e($m['title']) ?></a>
                                        <?php endforeach; ?>
                                </div>
                        </div>
                        <?php foreach (q("SELECT title, slug FROM pages WHERE is_active=1 ORDER BY sort, id") as $pg): ?>
                        <a href="<?= e(url('/' . $pg['slug'])) ?>"><?= e($pg['title']) ?></a>
                        <?php endforeach; ?>
                        <a href="<?= e(url('/news')) ?>">Статьи</a>
                        <a href="<?= e(url('/contacts')) ?>">Контакты</a>
                </nav>
                <?php if (setting('phone')): ?>
                <div class="header-phone">
                        <img class="ph-ico" src="<?= e(url('/assets/icons/phone.png')) ?>" alt="" width="30" height="30">
                        <span class="ph-body">
                                <strong><?= e(setting('phone')) ?></strong>
                                <a class="phone-link" href="<?= e(url('/callback')) ?>">Заказать звонок</a>
                        </span>
                </div>
                <?php endif; ?>
                <div class="header-tools">
                        <?php $vk = setting('social_vk'); $tg = setting('social_tg'); ?>
                        <a class="tool-ico" href="<?= e($vk !== '' ? $vk : url('/contacts')) ?>" title="ВКонтакте"<?= $vk !== '' ? ' target="_blank" rel="noopener"' : '' ?>><img src="<?= e(url('/assets/icons/vk.png')) ?>" alt="ВКонтакте" width="22" height="22"></a>
                        <a class="tool-ico" href="<?= e($tg !== '' ? $tg : url('/contacts')) ?>" title="Telegram"<?= $tg !== '' ? ' target="_blank" rel="noopener"' : '' ?>><img src="<?= e(url('/assets/icons/telegram.png')) ?>" alt="Telegram" width="22" height="22"></a>
                        <?php $cartN = cart_count(); ?>
                        <a class="cart-link" href="<?= e(url('/cart')) ?>">Корзина<?php if ($cartN): ?> <span class="cart-n"><?= $cartN ?></span><?php endif; ?></a>
                </div>
        </div>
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
                        <span class="muted">Работает на</span>
                        <a class="cms-brand" href="https://github.com/vikhtorowitch/opencat" target="_blank" rel="noopener" title="OpenCat — лёгкая CMS">
                                <img src="<?= e(url('/assets/logo.png')) ?>" alt="" width="16" height="16">                                <span>OpenCat</span>
                        </a>
                </div>
        </div>
</footer>
</body>
</html>
