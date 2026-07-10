<?php
/**
 * Swissly IT — Website-Check: PHP-Testlauf (ohne PHPUnit).
 * Aufruf: php tests/php/run-tests.php   →  Exit 0 = alles grün.
 */
declare(strict_types=1);

require __DIR__ . '/../../public/check-lib.php';

$fails = 0;
$total = 0;

function check(string $name, bool $cond): void
{
    global $fails, $total;
    $total++;
    if ($cond) {
        echo "  ok  $name\n";
    } else {
        $fails++;
        echo "FAIL  $name\n";
    }
}

function eq(string $name, mixed $actual, mixed $expected): void
{
    check($name, $actual === $expected);
    if ($actual !== $expected) {
        echo '      erwartet: ' . var_export($expected, true) . "\n";
        echo '      erhalten: ' . var_export($actual, true) . "\n";
    }
}

echo "── Katalog ──\n";
$cat = swy_check_catalog();
eq('katalog hat 19 checks', count($cat), 19);
eq('katalog erste id', array_key_first($cat), 'https_redirect');
eq('katalog letzte id', array_key_last($cat), 'datenschutz');
check('gewichte summieren auf 95', array_sum(array_map(fn($c) => $c[1], $cat)) === 95);

echo "── URL-Normalisierung ──\n";
eq('schema wird ergaenzt', swy_check_normalize_url('example.ch'), 'https://example.ch/');
eq('pfad+query bleiben', swy_check_normalize_url('http://example.ch/a?b=1'), 'http://example.ch/a?b=1');
eq('host lowercased', swy_check_normalize_url('https://EXAMPLE.CH'), 'https://example.ch/');
eq('ftp abgelehnt', swy_check_normalize_url('ftp://example.ch'), null);
eq('userinfo abgelehnt', swy_check_normalize_url('https://user:pw@example.ch'), null);
eq('port 8080 abgelehnt', swy_check_normalize_url('https://example.ch:8080'), null);
eq('port 443 erlaubt', swy_check_normalize_url('https://example.ch:443/'), 'https://example.ch:443/');
eq('leer abgelehnt', swy_check_normalize_url('   '), null);
eq('javascript-schema abgelehnt', swy_check_normalize_url('javascript:alert(1)'), null);

echo "── SSRF: oeffentliche IPs ──\n";
eq('8.8.8.8 public', swy_check_ip_is_public('8.8.8.8'), true);
eq('127.0.0.1 blockiert', swy_check_ip_is_public('127.0.0.1'), false);
eq('10.1.2.3 blockiert', swy_check_ip_is_public('10.1.2.3'), false);
eq('172.16.0.1 blockiert', swy_check_ip_is_public('172.16.0.1'), false);
eq('192.168.1.1 blockiert', swy_check_ip_is_public('192.168.1.1'), false);
eq('169.254.169.254 blockiert', swy_check_ip_is_public('169.254.169.254'), false);
eq('100.64.0.1 (CGNAT) blockiert', swy_check_ip_is_public('100.64.0.1'), false);
eq('0.0.0.0 blockiert', swy_check_ip_is_public('0.0.0.0'), false);
eq('::1 blockiert', swy_check_ip_is_public('::1'), false);
eq('fc00:: blockiert', swy_check_ip_is_public('fc00::1'), false);
eq('fe80:: blockiert', swy_check_ip_is_public('fe80::1'), false);
eq('2606:4700::1111 public', swy_check_ip_is_public('2606:4700:4700::1111'), true);

echo "── SSRF: Host-Aufloesung ──\n";
eq('ip-literal privat blockiert', swy_check_resolve_host('127.0.0.1'), []);
eq('ip-literal public erlaubt', swy_check_resolve_host('8.8.8.8'), ['8.8.8.8']);
check('localhost blockiert', swy_check_resolve_host('localhost') === []);

echo "── Redirect-Aufloesung ──\n";
eq('absolut', swy_check_resolve_redirect('https://a.ch/x', 'https://b.ch/y'), 'https://b.ch/y');
eq('root-relativ', swy_check_resolve_redirect('https://a.ch/x/y', '/z'), 'https://a.ch/z');
eq('relativ', swy_check_resolve_redirect('https://a.ch/x/y', 'z'), 'https://a.ch/x/z');
eq('protokoll-relativ', swy_check_resolve_redirect('https://a.ch/x', '//b.ch/y'), 'https://b.ch/y');
eq('leer', swy_check_resolve_redirect('https://a.ch/', ''), null);

echo "── HTML-Analyse: gute Seite ──\n";
$goodCtx = [
    'html'             => (string) file_get_contents(__DIR__ . '/fixtures/good.html'),
    'headers'          => [
        'content-type'              => 'text/html; charset=utf-8',
        'strict-transport-security' => 'max-age=31536000',
        'x-content-type-options'    => 'nosniff',
        'x-frame-options'           => 'DENY',
        'referrer-policy'           => 'strict-origin-when-cross-origin',
        'content-encoding'          => 'gzip',
    ],
    'ttfbMs'           => 320,
    'htmlBytes'        => 24 * 1024,
    'finalUrl'         => 'https://muster.ch/',
    'httpProbeScheme'  => 'https',
    'robotsOk'         => true,
    'robotsHasSitemap' => true,
    'sitemapOk'        => false,
    'faviconFileOk'    => false,
];
$good = swy_check_analyze($goodCtx);
eq('gute seite: 19 checks', count($good['checks']), 19);
$byId = [];
foreach ($good['checks'] as $c) { $byId[$c['id']] = $c; }
eq('gute seite: score 100', $good['score'], 100);
foreach (array_keys(swy_check_catalog()) as $id) {
    check("gute seite: $id = ok", ($byId[$id]['status'] ?? '') === 'ok');
}
eq('title len', $byId['title']['value']['len'], 42);
eq('img_alt values', $byId['img_alt']['value'], ['total' => 2, 'missing' => 0]);
check('checks in katalog-reihenfolge', array_keys($byId) === array_keys(swy_check_catalog()));

echo "── HTML-Analyse: schlechte Seite ──\n";
$badCtx = [
    'html'             => (string) file_get_contents(__DIR__ . '/fixtures/bad.html'),
    'headers'          => ['content-type' => 'text/html'],
    'ttfbMs'           => 2400,
    'htmlBytes'        => 600 * 1024,
    'finalUrl'         => 'http://alt.ch/',
    'httpProbeScheme'  => 'http',
    'robotsOk'         => false,
    'robotsHasSitemap' => false,
    'sitemapOk'        => false,
    'faviconFileOk'    => false,
];
$bad = swy_check_analyze($badCtx);
$byId = [];
foreach ($bad['checks'] as $c) { $byId[$c['id']] = $c; }
eq('https_redirect fail', $byId['https_redirect']['status'], 'fail');
eq('hsts fail', $byId['hsts']['status'], 'fail');
eq('clickjacking fail', $byId['clickjacking']['status'], 'fail');
eq('title warn (zu kurz)', $byId['title']['status'], 'warn');
eq('meta_description fail', $byId['meta_description']['status'], 'fail');
eq('h1 warn (mehrere)', $byId['h1']['status'], 'warn');
eq('h1 count', $byId['h1']['value']['count'], 2);
eq('img_alt fail', $byId['img_alt']['status'], 'fail');
eq('img_alt missing', $byId['img_alt']['value']['missing'], 3);
eq('og_tags fail', $byId['og_tags']['status'], 'fail');
eq('robots_sitemap fail', $byId['robots_sitemap']['status'], 'fail');
eq('viewport fail', $byId['viewport']['status'], 'fail');
eq('favicon warn', $byId['favicon']['status'], 'warn');
eq('lang_attr fail', $byId['lang_attr']['status'], 'fail');
eq('compression fail', $byId['compression']['status'], 'fail');
eq('ttfb fail', $byId['ttfb']['status'], 'fail');
eq('html_size fail', $byId['html_size']['status'], 'fail');
eq('impressum fail', $byId['impressum']['status'], 'fail');
eq('datenschutz fail', $byId['datenschutz']['status'], 'fail');
check('schlechte seite: score < 15', $bad['score'] < 15);

echo "── Grenzfälle ──\n";
$warnCtx = $goodCtx;
$warnCtx['httpProbeScheme'] = 'http'; // https aktiv, aber http leitet nicht um
$warn = swy_check_analyze($warnCtx);
$byId = [];
foreach ($warn['checks'] as $c) { $byId[$c['id']] = $c; }
eq('https ohne redirect => warn', $byId['https_redirect']['status'], 'warn');
$noImg = $goodCtx;
$noImg['html'] = '<!doctype html><html lang="de"><head><title>Ohne Bilder — trotzdem korrekt lang</title></head><body><h1>x</h1></body></html>';
$byId = [];
foreach (swy_check_analyze($noImg)['checks'] as $c) { $byId[$c['id']] = $c; }
eq('keine bilder => img_alt ok', $byId['img_alt']['status'], 'ok');

echo "── Scoring ──\n";
eq('band good', swy_check_band(85), 'good');
eq('band mid', swy_check_band(60), 'mid');
eq('band low', swy_check_band(59), 'low');

echo "\n$total Tests, $fails Fehler\n";
exit($fails === 0 ? 0 : 1);
