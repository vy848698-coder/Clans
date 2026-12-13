<?php
// The sitemap Google reads at /sitemap.xml (.htaccess rewrites it here), so new
// blog posts are listed as soon as they are published. URLs use the www host,
// the same one every page's <link rel="canonical"> names.

// db.php ends the script with a JSON error when the database is down. Catch that
// at shutdown and send the sitemap anyway, just without the blog posts.
$posts = [];
ob_start();
register_shutdown_function('render_sitemap');
require __DIR__ . '/db.php';
try {
    $posts = $pdo->query('SELECT id, created_at FROM posts WHERE hidden = 0 ORDER BY created_at DESC')->fetchAll();
} catch (Throwable $e) {
    // List the pages anyway.
}
exit;

function render_sitemap(): void {
global $posts;
while (ob_get_level()) ob_end_clean();
http_response_code(200);

$site = 'https://www.clansmachina.com/';

// Public pages: path => [priority, how often it changes]
$pages = [
    ''                                  => ['1.0', 'weekly'],
    'our-offering/home.html'            => ['0.9', 'weekly'],
    'our-offering/commercial.html'      => ['0.8', 'monthly'],
    'our-offering/housing-society.html' => ['0.8', 'monthly'],
    'solar-solutions/Ongrid.html'       => ['0.7', 'monthly'],
    'solar-solutions/Offgrid.html'      => ['0.7', 'monthly'],
    'solar-solutions/hybrid.html'       => ['0.7', 'monthly'],
    'calculator.html'                   => ['0.8', 'monthly'],
    'partnership.html'                  => ['0.7', 'monthly'],
    'testimonials.html'                 => ['0.6', 'monthly'],
    'faq.html'                          => ['0.6', 'monthly'],
    'careers.html'                      => ['0.4', 'monthly'],
    'footer.html'                       => ['0.3', 'yearly'],   // privacy policy + terms
    'blog.php'                          => ['0.7', 'weekly'],
];

$urls = [];
foreach ($pages as $path => [$priority, $freq]) {
    $file = __DIR__ . '/' . ($path === '' ? 'index.html' : $path);
    $urls[] = [$site . $path, is_file($file) ? date('Y-m-d', filemtime($file)) : null, $freq, $priority];
}

foreach ($posts as $p) {
    $urls[] = [$site . 'post.php?id=' . (int)$p['id'], substr((string)$p['created_at'], 0, 10), 'monthly', '0.6'];
}

header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
foreach ($urls as [$loc, $lastmod, $freq, $priority]) {
    echo "  <url>\n    <loc>", htmlspecialchars($loc, ENT_XML1), "</loc>\n";
    if ($lastmod) echo "    <lastmod>$lastmod</lastmod>\n";
    echo "    <changefreq>$freq</changefreq>\n    <priority>$priority</priority>\n  </url>\n";
}
echo "</urlset>\n";
}
