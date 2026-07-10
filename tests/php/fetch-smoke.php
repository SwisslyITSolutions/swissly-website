<?php
/**
 * Netz-Smoke-Test der Fetch-Schicht gegen eine echte URL.
 * Aufruf: php tests/php/fetch-smoke.php https://swisslyit.ch
 */
declare(strict_types=1);

require __DIR__ . '/../../public/check-lib.php';

$url = $argv[1] ?? 'https://swisslyit.ch';
$t0  = microtime(true);
$g   = swy_check_gather($url);
$dt  = round((microtime(true) - $t0) * 1000);

if (!$g['ok']) {
    echo "FEHLER: {$g['error']} ({$dt} ms)\n";
    exit(1);
}
$res = swy_check_analyze($g['ctx']);
echo "URL:    {$g['ctx']['finalUrl']}\n";
echo "Score:  {$res['score']}/100 (" . swy_check_band($res['score']) . ")\n";
echo "Dauer:  {$dt} ms · TTFB {$g['ctx']['ttfbMs']} ms · HTML " . round($g['ctx']['htmlBytes'] / 1024) . " KB\n";
foreach ($res['checks'] as $c) {
    printf("  %-24s %s %s\n", $c['id'], strtoupper($c['status']), json_encode($c['value']));
}
exit(0);
