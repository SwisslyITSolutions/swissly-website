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
