<?php
/**
 * Swissly IT — Website-Check: Analyse-Bibliothek
 * ================================================
 * Reine, testbare Funktionen fuer den Website-Check:
 *   - Check-Katalog (IDs, Kategorien, Gewichte)
 *   - URL-Normalisierung + SSRF-Gate (private/reservierte IPs blockiert)
 *   - Redirect-Aufloesung
 *   - HTML-Analyse + Scoring (I/O-frei)
 *   - Fetch-Schicht mit IP-Pinning
 *
 * Tests: php tests/php/run-tests.php
 */

declare(strict_types=1);

// ─── Check-Katalog ───────────────────────────────────────────────────────────
// id => [kategorie, gewicht] — Reihenfolge = Anzeigereihenfolge im Frontend.
// MUSS mit CHECK_IDS/CHECK_CATEGORY in src/data/websiteCheck.ts uebereinstimmen.
function swy_check_catalog(): array
{
    return [
        'https_redirect'         => ['security', 10],
        'hsts'                   => ['security', 5],
        'x_content_type_options' => ['security', 3],
        'clickjacking'           => ['security', 4],
        'referrer_policy'        => ['security', 2],
        'title'                  => ['seo', 8],
        'meta_description'       => ['seo', 8],
        'h1'                     => ['seo', 6],
        'img_alt'                => ['seo', 5],
        'og_tags'                => ['seo', 4],
        'robots_sitemap'         => ['seo', 4],
        'viewport'               => ['mobile', 8],
        'favicon'                => ['technik', 2],
        'lang_attr'              => ['technik', 2],
        'compression'            => ['technik', 5],
        'ttfb'                   => ['technik', 6],
        'html_size'              => ['technik', 3],
        'impressum'              => ['recht', 5],
        'datenschutz'            => ['recht', 5],
    ];
}

// ─── URL-Normalisierung ─────────────────────────────────────────────────────
// Ergaenzt fehlendes Schema (https), erzwingt http/https, Port 80/443, kein
// Userinfo. Liefert die kanonische URL oder null.
function swy_check_normalize_url(string $raw): ?string
{
    $raw = trim($raw);
    if ($raw === '' || strlen($raw) > 2048) {
        return null;
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $raw)) {
        $raw = 'https://' . $raw;
    }
    $p = parse_url($raw);
    if (!is_array($p)) {
        return null;
    }
    $scheme = strtolower((string) ($p['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    if (isset($p['user']) || isset($p['pass'])) {
        return null;
    }
    $host = strtolower((string) ($p['host'] ?? ''));
    if ($host === '') {
        return null;
    }
    // IDN (Umlaut-Domains) nach ASCII, falls intl vorhanden.
    if (function_exists('idn_to_ascii') && !str_starts_with($host, '[')) {
        $ascii = idn_to_ascii($host);
        if (is_string($ascii) && $ascii !== '') {
            $host = $ascii;
        }
    }
    $bareHost = trim($host, '[]');
    $isIp = filter_var($bareHost, FILTER_VALIDATE_IP) !== false;
    if (!$isIp && !preg_match('~^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$~', $host)) {
        return null;
    }
    $port = isset($p['port']) ? (int) $p['port'] : null;
    if ($port !== null && !in_array($port, [80, 443], true)) {
        return null;
    }
    $path  = (string) ($p['path'] ?? '');
    $query = isset($p['query']) ? '?' . $p['query'] : '';
    return $scheme . '://' . $host . ($port !== null ? ':' . $port : '')
        . ($path === '' ? '/' : $path) . $query;
}

// ─── SSRF-Gate ──────────────────────────────────────────────────────────────
function swy_check_ip_is_public(string $ip): bool
{
    // Deckt loopback, privat, link-local und reservierte Bereiche (v4+v6) ab.
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }
    // CGNAT 100.64.0.0/10 decken die PHP-Flags nicht ab.
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $l = ip2long($ip);
        if ($l !== false && $l >= ip2long('100.64.0.0') && $l <= ip2long('100.127.255.255')) {
            return false;
        }
    }
    return true;
}

// Liefert die Liste oeffentlicher IPs eines Hosts. [] = blockiert oder nicht
// aufloesbar. Ist AUCH NUR EINE aufgeloeste IP privat, wird alles blockiert
// (DNS-Rebinding/Split-Horizon-Schutz).
function swy_check_resolve_host(string $host): array
{
    $host = trim($host, '[]');
    if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
        return swy_check_ip_is_public($host) ? [$host] : [];
    }
    $ips = [];
    foreach ((dns_get_record($host, DNS_A) ?: []) as $r) {
        if (!empty($r['ip'])) {
            $ips[] = (string) $r['ip'];
        }
    }
    foreach ((dns_get_record($host, DNS_AAAA) ?: []) as $r) {
        if (!empty($r['ipv6'])) {
            $ips[] = (string) $r['ipv6'];
        }
    }
    if ($ips === []) {
        return [];
    }
    foreach ($ips as $ip) {
        if (!swy_check_ip_is_public($ip)) {
            return [];
        }
    }
    return $ips;
}

// ─── Redirect-Aufloesung (RFC-nah, ausreichend fuer Location-Header) ────────
function swy_check_resolve_redirect(string $base, string $location): ?string
{
    $location = trim($location);
    if ($location === '') {
        return null;
    }
    if (preg_match('~^https?://~i', $location)) {
        return $location;
    }
    $b = parse_url($base);
    if (!is_array($b) || empty($b['host'])) {
        return null;
    }
    $scheme = (string) ($b['scheme'] ?? 'https');
    $origin = $scheme . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
    if (str_starts_with($location, '//')) {
        return $scheme . ':' . $location;
    }
    if (str_starts_with($location, '/')) {
        return $origin . $location;
    }
    $dir = preg_replace('~[^/]*$~', '', (string) ($b['path'] ?? '/'));
    if ($dir === '' || $dir === null) {
        $dir = '/';
    }
    return $origin . $dir . $location;
}

// ─── HTML-Parsing ────────────────────────────────────────────────────────────
function swy_check_parse_html(string $html): DOMDocument
{
    $doc = new DOMDocument();
    // Encoding-Hinweis voranstellen, sonst interpretiert DOMDocument UTF-8 falsch.
    $prefixed = '<?xml encoding="utf-8"?>' . $html;
    @$doc->loadHTML($prefixed, LIBXML_NOERROR | LIBXML_NOWARNING);
    return $doc;
}

// ─── Analyse (pur — kein I/O; $ctx kommt von swy_check_gather bzw. Fixtures) ─
function swy_check_analyze(array $ctx): array
{
    $doc = swy_check_parse_html((string) $ctx['html']);
    $xp  = new DOMXPath($doc);
    $h   = (array) $ctx['headers'];

    $checks = [];
    $add = function (string $id, string $status, array $value = []) use (&$checks): void {
        $checks[] = ['id' => $id, 'status' => $status, 'value' => $value === [] ? new stdClass() : $value];
    };

    // security
    $probe = (string) $ctx['httpProbeScheme'];
    if (!str_starts_with((string) $ctx['finalUrl'], 'https://')) {
        $add('https_redirect', 'fail', ['scheme' => $probe]);
    } elseif ($probe === 'http') {
        $add('https_redirect', 'warn', ['scheme' => $probe]);
    } else {
        $add('https_redirect', 'ok', ['scheme' => $probe]);
    }
    $add('hsts', isset($h['strict-transport-security']) ? 'ok' : 'fail');
    $add('x_content_type_options', strtolower(trim((string) ($h['x-content-type-options'] ?? ''))) === 'nosniff' ? 'ok' : 'fail');
    $csp = strtolower((string) ($h['content-security-policy'] ?? ''));
    $add('clickjacking', (isset($h['x-frame-options']) || str_contains($csp, 'frame-ancestors')) ? 'ok' : 'fail');
    $add('referrer_policy', isset($h['referrer-policy']) ? 'ok' : 'fail');

    // seo
    $titleNode = $xp->query('//title')->item(0);
    $title = $titleNode ? trim($titleNode->textContent) : '';
    $tl = mb_strlen($title);
    $add('title', $title === '' ? 'fail' : (($tl >= 10 && $tl <= 60) ? 'ok' : 'warn'), ['len' => $tl]);

    $desc = '';
    foreach ($xp->query('//meta[@name]') as $m) {
        if (strtolower($m->getAttribute('name')) === 'description') {
            $desc = trim($m->getAttribute('content'));
            break;
        }
    }
    $dl = mb_strlen($desc);
    $add('meta_description', $desc === '' ? 'fail' : (($dl >= 50 && $dl <= 160) ? 'ok' : 'warn'), ['len' => $dl]);

    $h1Count = $xp->query('//h1')->length;
    $add('h1', $h1Count === 1 ? 'ok' : ($h1Count === 0 ? 'fail' : 'warn'), ['count' => $h1Count]);

    $imgs = $xp->query('//img');
    $total = $imgs->length;
    $missing = 0;
    foreach ($imgs as $img) {
        if (trim($img->getAttribute('alt')) === '') {
            $missing++;
        }
    }
    $imgStatus = ($total === 0 || $missing === 0) ? 'ok' : (($missing / $total) <= 0.2 ? 'warn' : 'fail');
    $add('img_alt', $imgStatus, ['total' => $total, 'missing' => $missing]);

    $og = [];
    foreach ($xp->query('//meta[@property]') as $m) {
        $prop = strtolower($m->getAttribute('property'));
        if (str_starts_with($prop, 'og:') && trim($m->getAttribute('content')) !== '') {
            $og[$prop] = true;
        }
    }
    $needed = ['og:title', 'og:description', 'og:image'];
    $missingOg = array_values(array_filter($needed, static fn(string $k): bool => empty($og[$k])));
    $add('og_tags', $missingOg === [] ? 'ok' : (count($missingOg) < 3 ? 'warn' : 'fail'), ['missing' => $missingOg]);

    $sitemapFound = (bool) $ctx['robotsHasSitemap'] || (bool) $ctx['sitemapOk'];
    $rsStatus = $ctx['robotsOk'] ? ($sitemapFound ? 'ok' : 'warn') : 'fail';
    $add('robots_sitemap', $rsStatus, ['robots' => (bool) $ctx['robotsOk'], 'sitemap' => $sitemapFound]);

    // mobile
    $viewport = false;
    foreach ($xp->query('//meta[@name]') as $m) {
        if (strtolower($m->getAttribute('name')) === 'viewport') {
            $viewport = true;
            break;
        }
    }
    $add('viewport', $viewport ? 'ok' : 'fail');

    // technik
    $iconLink = false;
    foreach ($xp->query('//link[@rel]') as $l) {
        if (str_contains(strtolower($l->getAttribute('rel')), 'icon')) {
            $iconLink = true;
            break;
        }
    }
    $add('favicon', ($iconLink || (bool) $ctx['faviconFileOk']) ? 'ok' : 'warn');

    $htmlEl = $doc->getElementsByTagName('html')->item(0);
    $add('lang_attr', ($htmlEl && trim($htmlEl->getAttribute('lang')) !== '') ? 'ok' : 'fail');

    $enc = strtolower((string) ($h['content-encoding'] ?? ''));
    $add('compression', in_array($enc, ['gzip', 'br', 'zstd'], true) ? 'ok' : 'fail', ['encoding' => $enc !== '' ? $enc : null]);

    $ms = (int) $ctx['ttfbMs'];
    $add('ttfb', $ms < 800 ? 'ok' : ($ms < 1800 ? 'warn' : 'fail'), ['ms' => $ms]);

    $kb = (int) round(((int) $ctx['htmlBytes']) / 1024);
    $add('html_size', $kb < 150 ? 'ok' : ($kb < 500 ? 'warn' : 'fail'), ['kb' => $kb]);

    // recht — Impressum/Datenschutz-Link in href ODER Linktext
    $hay = '';
    foreach ($xp->query('//a[@href]') as $a) {
        $hay .= ' ' . strtolower($a->getAttribute('href')) . ' ' . mb_strtolower($a->textContent);
    }
    $add('impressum', preg_match('~impressum|imprint|legal-?notice~', $hay) === 1 ? 'ok' : 'fail');
    $add('datenschutz', preg_match('~datenschutz|privacy~', $hay) === 1 ? 'ok' : 'fail');

    return ['score' => swy_check_score($checks), 'checks' => $checks];
}

// ─── Scoring ─────────────────────────────────────────────────────────────────
function swy_check_score(array $checks): int
{
    $catalog = swy_check_catalog();
    $max = 0;
    $earned = 0.0;
    foreach ($checks as $c) {
        $weight  = $catalog[$c['id']][1] ?? 0;
        $max    += $weight;
        $earned += $c['status'] === 'ok' ? $weight : ($c['status'] === 'warn' ? $weight / 2 : 0);
    }
    return $max > 0 ? (int) round($earned / $max * 100) : 0;
}

function swy_check_band(int $score): string
{
    return $score >= 85 ? 'good' : ($score >= 60 ? 'mid' : 'low');
}

// ─── Fetch-Schicht ───────────────────────────────────────────────────────────
// Ein Request pro Aufruf, Redirects werden MANUELL verfolgt: jede Hop-URL wird
// neu normalisiert, neu aufgeloest (SSRF-Gate) und die Verbindung per
// CURLOPT_RESOLVE auf die geprüfte IP gepinnt (DNS-Rebinding-Schutz).
function swy_check_fetch(string $url, array $opts = []): array
{
    $maxBytes     = (int) ($opts['maxBytes'] ?? 1572864); // 1.5 MB
    $allowPrivate = (bool) ($opts['allowPrivate'] ?? false); // NUR fuer lokale Tests
    $current      = $url;
    $redirects    = 0;

    while (true) {
        $norm = swy_check_normalize_url($current);
        if ($norm === null) {
            return ['ok' => false, 'error' => 'invalid_url'];
        }
        $p    = parse_url($norm);
        $host = (string) $p['host'];
        $port = isset($p['port']) ? (int) $p['port'] : (($p['scheme'] === 'https') ? 443 : 80);

        $pin = null;
        if (!$allowPrivate) {
            $ips = swy_check_resolve_host($host);
            if ($ips === []) {
                return ['ok' => false, 'error' => 'blocked_url'];
            }
            $pin = $host . ':' . $port . ':' . $ips[0];
        }

        $headers   = [];
        $body      = '';
        $truncated = false;
        $ch = curl_init($norm);
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT      => 'SwisslyCheck/1.0 (+https://swisslyit.ch/website-check/)',
            CURLOPT_ENCODING       => '', // gzip/br anbieten und dekodieren
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$headers): int {
                $t = trim($line);
                $i = strpos($t, ':');
                if ($i !== false) {
                    $headers[strtolower(substr($t, 0, $i))] = trim(substr($t, $i + 1));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION  => static function ($c, string $chunk) use (&$body, &$truncated, $maxBytes): int {
                if (strlen($body) + strlen($chunk) > $maxBytes) {
                    $body .= substr($chunk, 0, $maxBytes - strlen($body));
                    $truncated = true;
                    return -1; // Abbruch — curl meldet CURLE_WRITE_ERROR
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        if ($pin !== null) {
            curl_setopt($ch, CURLOPT_RESOLVE, [$pin]);
        }
        curl_exec($ch);
        $errno  = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $ttfb   = (int) round(curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME) * 1000);
        curl_close($ch);

        if (!$truncated && $errno !== 0) {
            if ($errno === CURLE_OPERATION_TIMEDOUT) {
                return ['ok' => false, 'error' => 'timeout'];
            }
            if ($errno === CURLE_COULDNT_RESOLVE_HOST) {
                return ['ok' => false, 'error' => 'dns_error'];
            }
            return ['ok' => false, 'error' => 'unreachable'];
        }

        if ($status >= 300 && $status < 400 && isset($headers['location'])) {
            if (++$redirects > 5) {
                return ['ok' => false, 'error' => 'unreachable'];
            }
            $next = swy_check_resolve_redirect($norm, $headers['location']);
            if ($next === null) {
                return ['ok' => false, 'error' => 'unreachable'];
            }
            $current = $next;
            continue;
        }

        return [
            'ok' => true, 'error' => null, 'status' => $status, 'headers' => $headers,
            'body' => $body, 'ttfbMs' => $ttfb, 'bytes' => strlen($body),
            'finalUrl' => $norm, 'redirects' => $redirects, 'truncated' => $truncated,
        ];
    }
}

// ─── Orchestrierung: alles einsammeln, was die Analyse braucht ──────────────
function swy_check_gather(string $inputUrl, array $opts = []): array
{
    $main = swy_check_fetch($inputUrl, $opts);
    if (!$main['ok']) {
        return $main;
    }
    if ($main['status'] >= 400) {
        return ['ok' => false, 'error' => 'unreachable'];
    }
    $ct = strtolower((string) ($main['headers']['content-type'] ?? ''));
    if ($ct !== '' && !str_contains($ct, 'html')) {
        return ['ok' => false, 'error' => 'not_html'];
    }

    $p      = parse_url($main['finalUrl']);
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $small  = ['maxBytes' => 131072] + $opts;

    // Landet http:// auf https? (nur relevant, wenn die Seite selbst https ist)
    $probeScheme = 'http';
    if ($p['scheme'] === 'https') {
        $probe = swy_check_fetch('http://' . $p['host'] . '/', ['maxBytes' => 65536] + $opts);
        // 'none' = Port 80 antwortet gar nicht — kein Klartext-Zugang, gilt als ok.
        $probeScheme = $probe['ok']
            ? (str_starts_with((string) $probe['finalUrl'], 'https://') ? 'https' : 'http')
            : 'none';
    }

    $robots           = swy_check_fetch($origin . '/robots.txt', $small);
    $robotsOk         = $robots['ok'] && $robots['status'] === 200
        && str_contains(strtolower((string) ($robots['headers']['content-type'] ?? 'text/plain')), 'text');
    $robotsHasSitemap = $robotsOk && preg_match('~^\s*sitemap\s*:~im', $robots['body']) === 1;

    $sitemapOk = false;
    if (!$robotsHasSitemap) {
        $sm        = swy_check_fetch($origin . '/sitemap.xml', $small);
        $sitemapOk = $sm['ok'] && $sm['status'] === 200;
    }

    // favicon.ico nur anfragen, wenn das HTML keinerlei icon-Link enthaelt.
    $faviconFileOk = false;
    if (stripos($main['body'], 'icon') === false) {
        $fav           = swy_check_fetch($origin . '/favicon.ico', $small);
        $faviconFileOk = $fav['ok'] && $fav['status'] === 200;
    }

    return ['ok' => true, 'ctx' => [
        'html'             => $main['body'],
        'headers'          => $main['headers'],
        'ttfbMs'           => $main['ttfbMs'],
        'htmlBytes'        => $main['bytes'],
        'finalUrl'         => $main['finalUrl'],
        'httpProbeScheme'  => $probeScheme,
        'robotsOk'         => $robotsOk,
        'robotsHasSitemap' => $robotsHasSitemap,
        'sitemapOk'        => $sitemapOk,
        'faviconFileOk'    => $faviconFileOk,
    ]];
}
