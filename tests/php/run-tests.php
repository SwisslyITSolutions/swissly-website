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

echo "\n$total Tests, $fails Fehler\n";
exit($fails === 0 ? 0 : 1);
