<?php
// OpenCat — SEO-модуль: мета-теги, canonical, Open Graph, JSON-LD, sitemap, robots, редиректы

/** Задать контекст страницы для layout */
function ctx(?string $title, ?string $desc = null, string $canonicalPath = '', string $ogType = 'website', ?string $ogImage = null): void {
        global $CTX;
        $desc = (string)$desc;
        $CTX = [
                'title'    => ($title !== '' && $title !== null) ? $title : setting('site_name'),
                'desc'     => $desc !== '' ? $desc : excerpt(setting('meta_desc_default'), 160),
                'canonical'=> canonical_url($canonicalPath !== '' ? $canonicalPath : current_path()),
                'og_type'  => $ogType,
                'og_image' => $ogImage ? img_abs((string)$ogImage) : '',
                'jsonld'   => [],
        ];
}

/** Добавить JSON-LD объект на страницу */
function ctx_jsonld(array $obj): void {
        global $CTX;
        if (!empty($CTX)) $CTX['jsonld'][] = $obj;
}

/** Абсолютный URL картинки из uploads (для OG и JSON-LD) */
function img_abs(?string $f): string {
        $f = (string)$f;
        if ($f === '') return '';
        if (strpos($f, 'http://') === 0 || strpos($f, 'https://') === 0) return $f;
        return site_url() . '/uploads/' . ltrim($f, '/');
}

/** 301/302-редиректы из админки (таблица redirects) */
function apply_redirects(): void {
        try {
                $p = mb_strtolower(rtrim(current_path(), '/'), 'UTF-8');
                if ($p === '') $p = '/';
                $r = q1("SELECT * FROM redirects WHERE LOWER(from_url)=? LIMIT 1", [$p]);
                if ($r) {
                        $to = $r['to_url'];
                        if (strpos($to, '/') === 0) $to = url($to);
                        header('Location: ' . $to, true, (int)$r['code'] ?: 301);
                        exit;
                }
        } catch (Throwable $e) { /* таблицы ещё нет — пропускаем */ }
}

/** sitemap.xml — все активные разделы, товары, страницы, новости */
function render_sitemap(): void {
        global $nocache;
        $nocache = true;
        header('Content-Type: application/xml; charset=utf-8');
        $today = date('Y-m-d');
        $urls = [['loc' => canonical_url('/'), 'lastmod' => $today, 'pri' => '1.0']];

        foreach (categories_tree()['byId'] as $c) {
                $urls[] = ['loc' => canonical_url(cat_url($c)), 'lastmod' => substr((string)$c['updated_at'], 0, 10) ?: $today, 'pri' => '0.8'];
        }
        foreach (q("SELECT * FROM products WHERE is_active=1") as $p) {
                $urls[] = ['loc' => canonical_url(product_url($p)), 'lastmod' => substr((string)$p['updated_at'], 0, 10) ?: $today, 'pri' => '0.7'];
        }
        foreach (q("SELECT slug, updated_at FROM pages WHERE is_active=1") as $pg) {
                $urls[] = ['loc' => canonical_url('/' . $pg['slug']), 'lastmod' => substr((string)$pg['updated_at'], 0, 10) ?: $today, 'pri' => '0.6'];
        }
        foreach (q("SELECT slug, published_at, updated_at FROM news WHERE is_active=1") as $n) {
                $d = substr((string)($n['updated_at'] ?: $n['published_at']), 0, 10) ?: $today;
                $urls[] = ['loc' => canonical_url('/news/' . $n['slug']), 'lastmod' => $d, 'pri' => '0.6'];
        }

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
                echo '  <url><loc>' . e($u['loc']) . '</loc><lastmod>' . e($u['lastmod']) . '</lastmod><priority>' . $u['pri'] . '</priority></url>' . "\n";
        }
        echo '</urlset>';
}

/** robots.txt */
function render_robots(): void {
        global $nocache;
        $nocache = true;
        header('Content-Type: text/plain; charset=utf-8');
        echo "User-agent: *\n";
        echo "Disallow: /admin/\n";
        echo "Disallow: /cart\n";
        echo "Disallow: /search\n";
        echo "Host: " . preg_replace('#^https?://#', '', site_url()) . "\n";
        echo "Sitemap: " . site_url() . "/sitemap.xml\n";
        echo setting('robots_extra');
}
