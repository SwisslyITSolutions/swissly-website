# Website-Check Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Besucher von swisslyit.ch geben ihre Website-URL ein und erhalten sofort eine Analyse (Score 0–100, 19 Checks in 5 Kategorien) mit Empfehlungen; Google-PSI-Score lädt asynchron nach; optionaler E-Mail-Report erzeugt einen Notion-Lead.

**Architecture:** Statische Astro-Seite (DE `/website-check/`, EN `/en/website-check/`) mit Vanilla-JS-Widget, das per fetch einen PHP-Endpoint (`public/check-handler.php`, Muster wie `contact-handler.php`) aufruft. Die Analyse-Logik liegt SSRF-sicher und testbar in `public/check-lib.php`. PHP liefert nur Check-IDs/Status/Messwerte; alle Texte liegen im Frontend-Dict (DE/EN).

**Tech Stack:** Astro 6 (static, Tailwind v4), PHP 8.1+ (Hostpoint, ohne Composer), curl + DOMDocument, Cloudflare Turnstile, Notion API, Google PageSpeed Insights API, vitest + AstroContainer, Playwright.

**Spec:** `docs/superpowers/specs/2026-07-10-website-check-design.md` (freigegeben).

## Global Constraints

- PHP-Ziel: 8.1+ auf Hostpoint Shared Hosting; KEINE Composer-Pakete; nur curl/DOM/intl/mbstring-Standarderweiterungen.
- Frontend: Vanilla JS in Astro `<script>` (kein Framework), Tailwind-v4-Klassen mit bestehenden Tokens (`bg-navy-900`, `bg-navy-800`, `text-white/70`, `gold`, `gold-bright`, `offwhite`, `ink`, `container-x`, `font-display`, `font-mono`, `data-reveal`).
- i18n: JEDER sichtbare Text kommt aus `src/data/websiteCheck.ts` (DE) bzw. `src/data/en/websiteCheck.ts` (EN) — nichts hartkodieren. DE/EN-Schlüsselparität wird per TypeScript-Typ UND vitest erzwungen.
- Der PHP-Handler liefert NUR `{id, status, value}` pro Check — keine sichtbaren Texte (Ausnahme: Report-MAILS, deren Texte bewusst im Handler liegen).
- HTTP-Kontrakt: immer JSON; HTTP 200 mit `{"ok":false,"error":"<code>"}` für fachliche Fehler, HTTP 429 für Rate-Limit, 405 für Nicht-POST.
- Fehlercodes (fix): `invalid_url`, `blocked_url`, `dns_error`, `unreachable`, `timeout`, `not_html`, `rate_limited`, `turnstile_failed`, `server_error`, `psi_unavailable`, `not_analyzed`, `invalid_email`.
- Check-IDs (fix, 19 Stück, Reihenfolge = Anzeigereihenfolge): `https_redirect, hsts, x_content_type_options, clickjacking, referrer_policy, title, meta_description, h1, img_alt, og_tags, robots_sitemap, viewport, favicon, lang_attr, compression, ttfb, html_size, impressum, datenschutz`.
- Kategorien (fix): `security, seo, technik, mobile, recht`. Status: `ok | warn | fail`. Score-Bänder: ≥85 `good`, 60–84 `mid`, <60 `low`.
- Secrets nur in `public/config.php` (Server, gitignored) bzw. `.env` — nie committen.
- Commits: Deutsch, Conventional-Commit-Stil wie bisher (`feat(check): …`), jeweils mit `Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>`.
- Alle Befehle laufen im Repo-Root `C:\Users\Admin\Code\swissly\swissly-website-neu` (Git Bash).

## Datei-Landkarte

| Datei | Verantwortung |
|---|---|
| `public/check-lib.php` (neu) | Katalog, URL-Normalisierung + SSRF-Gate, Redirect-Auflösung, HTML-Analyse (pur), Scoring, Fetch-Schicht |
| `public/check-handler.php` (neu) | HTTP-Schicht: Routing `action=analyze|psi|report`, Rate-Limit, Turnstile, Cache, JSONL-Log, Notion, Mails |
| `public/check-data/.htaccess` (neu) | Sperrt Cache/Log-Verzeichnis über HTTP |
| `public/config.php.example` (ändern) | Doku `PSI_API_KEY` |
| `src/data/websiteCheck.ts` (neu) | DE-Dict: Typen, IDs, Kategorien, Texte, Fehler, UI-Strings, `fillTemplate()` |
| `src/data/en/websiteCheck.ts` (neu) | EN-Dict, typgleich |
| `src/i18n/ui.ts` (ändern) | `nav.websiteCheck` DE/EN |
| `src/components/sections/WebsiteCheckWidget.astro` (neu) | Widget: Formular, Progress, Ergebnis-Rendering, PSI-Karte, Report-Formular, Autostart |
| `src/components/sections/WebsiteCheckTeaser.astro` (neu) | Startseiten-Sektion mit URL-Feld (GET-Form → Check-Seite) |
| `src/pages/website-check.astro`, `src/pages/en/website-check.astro` (neu) | Landingpages DE/EN |
| `src/pages/index.astro`, `src/pages/en/index.astro` (ändern) | Teaser einbinden |
| `src/components/layout/Header.astro`, `Footer.astro` (ändern) | Nav-Links |
| `src/data/legal.ts` (ändern) | Datenschutz-Abschnitt «Website-Check» |
| `tests/php/run-tests.php`, `tests/php/fixtures/*.html`, `tests/php/fetch-smoke.php` (neu) | PHP-Tests (assert-basiert, ohne PHPUnit) |
| `tests/website-check-data.test.ts`, `tests/website-check-page.test.ts` (neu), `tests/header.test.ts`, `tests/footer.test.ts`, `tests/home.test.ts`, `tests/legal.test.ts` (ändern) | vitest |
| `tests/e2e/website-check.spec.ts` (neu), `playwright.config.ts` (ändern) | E2E mit gemocktem Handler |

---

### Task 1: PHP lokal installieren

**Files:** keine Repo-Änderung (Tooling).

**Interfaces:**
- Produces: lauffähiges `php` CLI mit Erweiterungen `curl`, `dom`, `mbstring`, `openssl` — Voraussetzung für Tasks 2–7.

- [ ] **Step 1: PHP via winget installieren**

Run: `winget install --id PHP.PHP.8.3 --accept-source-agreements --accept-package-agreements`
Expected: erfolgreich installiert (danach neue Shell öffnen bzw. PATH neu laden). Fallback, falls die Paket-ID nicht existiert: `winget search php` und die aktuelle 8.x-ID nehmen. Zweiter Fallback: ZIP von https://windows.php.net/download/ (VS17 x64 Non Thread Safe) nach `C:\php` entpacken und `C:\php` dem PATH voranstellen für die Session: `export PATH="/c/php:$PATH"`.

- [ ] **Step 2: Erweiterungen aktivieren**

PHP unter Windows braucht eine `php.ini`. Ort feststellen: `php --ini`. Falls «Loaded Configuration File: (none)»: im PHP-Installationsordner `php.ini-development` nach `php.ini` kopieren. Dann in der `php.ini` diese Zeilen einkommentieren/ergänzen (führendes `;` entfernen):

```ini
extension_dir = "ext"
extension=curl
extension=mbstring
extension=openssl
extension=intl
```

- [ ] **Step 3: Verifizieren**

Run: `php -v && php -m | grep -iE "curl|dom|mbstring|openssl|intl"`
Expected: PHP 8.x; Liste enthält `curl`, `dom` (Teil von Standard), `mbstring`, `openssl`, `intl`. Falls `intl` nicht ladbar (fehlende ICU-DLLs): weglassen — `check-lib.php` behandelt `idn_to_ascii` optional.

---

### Task 2: check-lib.php — URL-Normalisierung + SSRF-Gate (TDD)

**Files:**
- Create: `public/check-lib.php`
- Create: `tests/php/run-tests.php`

**Interfaces:**
- Produces (von späteren Tasks benutzt):
  - `swy_check_catalog(): array` — `['<id>' => ['<kategorie>', <gewicht:int>], …]`, 19 Einträge in Anzeigereihenfolge.
  - `swy_check_normalize_url(string $raw): ?string` — normalisierte URL oder `null`.
  - `swy_check_ip_is_public(string $ip): bool`
  - `swy_check_resolve_host(string $host): array` — Liste öffentlicher IPs, `[]` = blockiert.
  - `swy_check_resolve_redirect(string $base, string $location): ?string` — absolute Ziel-URL.

- [ ] **Step 1: Test-Harness + fehlschlagende Tests schreiben**

Create `tests/php/run-tests.php`:

```php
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
```

- [ ] **Step 2: Tests laufen lassen — müssen fehlschlagen**

Run: `php tests/php/run-tests.php`
Expected: Fatal error (`check-lib.php` existiert nicht / Funktionen fehlen).

- [ ] **Step 3: `public/check-lib.php` anlegen (Teil 1)**

```php
<?php
/**
 * Swissly IT — Website-Check: Analyse-Bibliothek
 * ================================================
 * Reine, testbare Funktionen fuer den Website-Check:
 *   - Check-Katalog (IDs, Kategorien, Gewichte)
 *   - URL-Normalisierung + SSRF-Gate (private/reservierte IPs blockiert)
 *   - Redirect-Aufloesung
 *   - HTML-Analyse + Scoring (I/O-frei, Task 3)
 *   - Fetch-Schicht mit IP-Pinning (Task 4)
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
```

- [ ] **Step 4: Tests laufen lassen — müssen grün sein**

Run: `php tests/php/run-tests.php`
Expected: `… Tests, 0 Fehler`, Exit-Code 0. Hinweis: die `localhost`/DNS-Tests brauchen Internet bzw. lokale Resolver; `localhost` löst auf 127.0.0.1 → blockiert.

- [ ] **Step 5: Commit**

```bash
git add public/check-lib.php tests/php/run-tests.php
git commit -m "feat(check): Analyse-Bibliothek Teil 1 — URL-Normalisierung + SSRF-Gate

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 3: check-lib.php — HTML-Analyse + Scoring (TDD)

**Files:**
- Modify: `public/check-lib.php` (ans Ende anfügen)
- Create: `tests/php/fixtures/good.html`, `tests/php/fixtures/bad.html`
- Modify: `tests/php/run-tests.php` (Tests anfügen)

**Interfaces:**
- Consumes: `swy_check_catalog()` (Task 2).
- Produces:
  - `swy_check_analyze(array $ctx): array` — `['score' => int, 'checks' => [['id'=>string,'status'=>'ok|warn|fail','value'=>array|stdClass], …]]` in Katalog-Reihenfolge.
  - `$ctx`-Shape (Kontrakt zur Fetch-Schicht, Task 4): `['html'=>string, 'headers'=>array lowercase-Keys, 'ttfbMs'=>int, 'htmlBytes'=>int, 'finalUrl'=>string, 'httpProbeScheme'=>'https'|'http'|'none', 'robotsOk'=>bool, 'robotsHasSitemap'=>bool, 'sitemapOk'=>bool, 'faviconFileOk'=>bool]`
  - `swy_check_score(array $checks): int` (0–100), `swy_check_band(int $score): string` (`good|mid|low`).
  - `value`-Felder pro Check: `https_redirect {scheme}`, `title {len}`, `meta_description {len}`, `h1 {count}`, `img_alt {total, missing}`, `og_tags {missing: string[]}`, `robots_sitemap {robots, sitemap}`, `compression {encoding}`, `ttfb {ms}`, `html_size {kb}` — alle übrigen `{}` (leeres Objekt).

- [ ] **Step 1: Fixtures anlegen**

Create `tests/php/fixtures/good.html`:

```html
<!doctype html>
<html lang="de-CH">
  <head>
    <meta charset="utf-8" />
    <title>Muster AG — Schreinerei in Luzern mit Herz</title>
    <meta name="description" content="Die Schreinerei Muster AG in Luzern fertigt Möbel nach Mass, repariert und berät persönlich. Jetzt unverbindlich anfragen und beraten lassen." />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta property="og:title" content="Muster AG" />
    <meta property="og:description" content="Schreinerei in Luzern" />
    <meta property="og:image" content="https://muster.ch/og.jpg" />
    <link rel="icon" href="/favicon.svg" />
  </head>
  <body>
    <h1>Schreinerei Muster AG</h1>
    <img src="/werkstatt.jpg" alt="Unsere Werkstatt" />
    <img src="/team.jpg" alt="Das Team" />
    <a href="/impressum/">Impressum</a>
    <a href="/datenschutz/">Datenschutzerklärung</a>
  </body>
</html>
```

Create `tests/php/fixtures/bad.html`:

```html
<html>
  <head>
    <title>Home</title>
  </head>
  <body>
    <h1>Willkommen</h1>
    <h1>Nochmals Willkommen</h1>
    <img src="/a.jpg" />
    <img src="/b.jpg" />
    <img src="/c.jpg" alt="" />
    <a href="/kontakt">Kontakt</a>
  </body>
</html>
```

- [ ] **Step 2: Fehlschlagende Tests anfügen**

In `tests/php/run-tests.php` VOR der Zeile `echo "\n$total Tests, $fails Fehler\n";` einfügen:

```php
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
```

- [ ] **Step 3: Laufen lassen — muss fehlschlagen**

Run: `php tests/php/run-tests.php`
Expected: Fatal error `swy_check_analyze` nicht definiert.

- [ ] **Step 4: Analyse + Scoring in `public/check-lib.php` anfügen**

```php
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
```

- [ ] **Step 5: Tests laufen lassen — grün**

Run: `php tests/php/run-tests.php`
Expected: `0 Fehler`, Exit 0. Achtung Detail: `good.html` hat einen 42-Zeichen-Titel («Muster AG — Schreinerei in Luzern mit Herz» — em-dash zählt als 1) — falls `title len` fehlschlägt, mb_strlen-Zählung prüfen, nicht die Fixture ändern, bis die Zahl verstanden ist.

- [ ] **Step 6: Commit**

```bash
git add public/check-lib.php tests/php/run-tests.php tests/php/fixtures
git commit -m "feat(check): HTML-Analyse mit 19 Checks + gewichtetes Scoring

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 4: check-lib.php — Fetch-Schicht mit IP-Pinning

**Files:**
- Modify: `public/check-lib.php` (ans Ende anfügen)
- Create: `tests/php/fetch-smoke.php`

**Interfaces:**
- Consumes: `swy_check_normalize_url`, `swy_check_resolve_host`, `swy_check_resolve_redirect` (Task 2), `$ctx`-Shape (Task 3).
- Produces:
  - `swy_check_fetch(string $url, array $opts = []): array` — Einzelrequest ohne Auto-Redirect. Erfolg: `['ok'=>true,'error'=>null,'status'=>int,'headers'=>array,'body'=>string,'ttfbMs'=>int,'bytes'=>int,'finalUrl'=>string,'redirects'=>int,'truncated'=>bool]`. Fehler: `['ok'=>false,'error'=>'invalid_url|blocked_url|dns_error|timeout|unreachable']`. `$opts`: `maxBytes` (default 1.5 MB), `allowPrivate` (NUR Tests).
  - `swy_check_gather(string $inputUrl, array $opts = []): array` — Orchestrierung (Hauptseite, HTTP-Probe, robots.txt, ggf. sitemap.xml, ggf. favicon.ico). Erfolg: `['ok'=>true,'ctx'=>…]` (Shape aus Task 3), Fehler: `['ok'=>false,'error'=>…]` (zusätzlich `not_html`).

- [ ] **Step 1: Fetch-Schicht in `public/check-lib.php` anfügen**

```php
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
```

- [ ] **Step 2: Smoke-Skript anlegen**

Create `tests/php/fetch-smoke.php`:

```php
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
```

- [ ] **Step 3: Regressionstests + Smoke laufen lassen**

Run: `php tests/php/run-tests.php`
Expected: weiterhin 0 Fehler.

Run: `php tests/php/fetch-smoke.php https://swisslyit.ch`
Expected: Score wird ausgegeben, 19 Check-Zeilen, Dauer < 10 000 ms. Zusätzlich SSRF-Negativprobe:

Run: `php -r "require 'public/check-lib.php'; var_export(swy_check_fetch('http://127.0.0.1/')['error']);"`
Expected: `'blocked_url'`

Run: `php tests/php/fetch-smoke.php https://ecs-luzern.ch`
Expected: läuft durch (zweite echte Site, andere Hosting-Umgebung).

- [ ] **Step 4: Commit**

```bash
git add public/check-lib.php tests/php/fetch-smoke.php
git commit -m "feat(check): SSRF-sichere Fetch-Schicht mit IP-Pinning + Smoke-Skript

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 5: check-handler.php — action=analyze (Rate-Limit, Turnstile, Cache, Log)

**Files:**
- Create: `public/check-handler.php`
- Create: `public/check-data/.htaccess`
- Modify: `public/config.php.example`

**Interfaces:**
- Consumes: `swy_check_normalize_url`, `swy_check_gather`, `swy_check_analyze`, `swy_check_band`, `swy_check_catalog` (Tasks 2–4).
- Produces (HTTP-Kontrakt für Widget, Tasks 6/7 erweitern das Routing):
  - `POST /check-handler.php` mit `action=analyze&url=…&cf-turnstile-response=…` (form-encoded) →
    `{"ok":true,"score":73,"band":"mid","finalUrl":"https://…/","checks":[{"id":"…","status":"…","value":{…}},…],"psiAvailable":false,"generatedAt":"…"}`
    oder `{"ok":false,"error":"<code>"}`; HTTP 429 bei Rate-Limit, 405 bei Nicht-POST.
  - Analyze-Cache-Datei `public/check-data/cache/an_<md5(normUrl)>.json` (TTL 1 h) — Task 6/7 lesen diese.
  - Helfer im Handler: `swy_wc_json(array $payload, int $status = 200): never`, `swy_wc_rate_limit(string $bucket, int $max, int $window, string $ip): void`, `swy_wc_client_ip(string $trustedProxy): string`, `swy_wc_verify_turnstile(string $secret, string $token, string $ip): bool`.

- [ ] **Step 1: Schutz-`.htaccess` anlegen**

Create `public/check-data/.htaccess`:

```apache
# Cache/Logs des Website-Checks duerfen NIE ueber HTTP lesbar sein.
Require all denied
```

- [ ] **Step 2: Handler anlegen**

Create `public/check-handler.php`:

```php
<?php
/**
 * Swissly IT — Website-Check Handler
 * ====================================
 * JSON-API fuer das Check-Widget. Actions:
 *   analyze — prueft eine URL (Rate-Limit 5/10 min/IP, Turnstile wenn Secret gesetzt)
 *   psi     — Google-PageSpeed-Proxy (Task 6)
 *   report  — E-Mail-Report + Notion-Lead (Task 7)
 *
 * Antworten: immer JSON. Fachliche Fehler als {"ok":false,"error":code} mit
 * HTTP 200; 429 nur fuers Rate-Limit, 405 fuer Nicht-POST.
 *
 * ┌──────────────────────────────────────────────────────────────────┐
 * │                    MANUAL TEST CHECKLIST (Staging)               │
 * ├──────────────────────────────────────────────────────────────────┤
 * │ 1. ANALYZE   curl -s -X POST https://test.swisslyit.ch/check-handler.php \
 * │                -d "action=analyze&url=https://ecs-luzern.ch"     │
 * │              → {"ok":true,"score":…}  (nur wenn TURNSTILE_SECRET │
 * │                leer; sonst {"ok":false,"error":"turnstile_failed"}) │
 * │ 2. BLOCKED   … -d "action=analyze&url=http://127.0.0.1/"         │
 * │              → {"ok":false,"error":"blocked_url"}                │
 * │ 3. RATELIMIT 6× Request 1 in 10 min → 6. Antwort HTTP 429        │
 * │ 4. PSI       -d "action=psi&url=…" nach Analyze                  │
 * │              → Score-JSON (mit PSI_API_KEY) bzw. psi_unavailable │
 * │ 5. REPORT    -d "action=report&url=…&email=test@x.ch&lang=de"    │
 * │              → {"ok":true}; Notion-Lead «Website-Check» + 2 Mails│
 * │ 6. HONEYPOT  report mit company_url=x → {"ok":true}, KEINE Mails │
 * └──────────────────────────────────────────────────────────────────┘
 */

declare(strict_types=1);

require __DIR__ . '/check-lib.php';

// ─── Config (Muster wie contact-handler.php) ────────────────────────────────
$configFile = __DIR__ . '/config.php';
if (is_file($configFile)) {
    require $configFile;
}
$notionToken     = getenv('NOTION_TOKEN')       ?: (defined('NOTION_TOKEN')       ? NOTION_TOKEN       : '');
$notionDbId      = getenv('NOTION_LEADS_DB_ID') ?: (defined('NOTION_LEADS_DB_ID') ? NOTION_LEADS_DB_ID : '');
$mailTo          = getenv('CONTACT_MAIL_TO')    ?: (defined('CONTACT_MAIL_TO')    ? CONTACT_MAIL_TO    : '');
$trustedProxy    = getenv('TRUSTED_PROXY')      ?: (defined('TRUSTED_PROXY')      ? TRUSTED_PROXY      : '');
$turnstileSecret = getenv('TURNSTILE_SECRET')   ?: (defined('TURNSTILE_SECRET')   ? TURNSTILE_SECRET   : '');
$psiKey          = getenv('PSI_API_KEY')        ?: (defined('PSI_API_KEY')        ? PSI_API_KEY        : '');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// ─── Helfer ──────────────────────────────────────────────────────────────────
function swy_wc_json(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Client-IP wie im contact-handler: XFF nur hinter konfiguriertem Proxy.
function swy_wc_client_ip(string $trustedProxy): string
{
    $remoteAddr = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $clientIp   = $remoteAddr;
    if ($trustedProxy !== '') {
        $trusted = array_map('trim', explode(',', $trustedProxy));
        if (in_array($remoteAddr, $trusted, true) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $clientIp = trim((string) explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        }
    }
    $ip = preg_replace('/[^0-9a-fA-F.:_-]/', '', $clientIp);
    return $ip === '' ? '0.0.0.0' : $ip;
}

// Datei-basiertes Rate-Limit pro IP und Bucket (an|psi|rp).
function swy_wc_rate_limit(string $bucket, int $max, int $window, string $ip): void
{
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'swissly_wc';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $file    = $dir . DIRECTORY_SEPARATOR . $bucket . '_' . md5($ip) . '.json';
    $now     = time();
    $history = [];
    if (is_file($file)) {
        $decoded = json_decode((string) file_get_contents($file), true);
        $history = is_array($decoded) ? $decoded : [];
    }
    $history = array_values(array_filter($history, static fn(int $t): bool => $t > $now - $window));
    if (count($history) >= $max) {
        header('Retry-After: ' . max(1, ($history[0] + $window) - $now));
        swy_wc_json(['ok' => false, 'error' => 'rate_limited'], 429);
    }
    $history[] = $now;
    file_put_contents($file, json_encode($history), LOCK_EX);
}

// Cloudflare Turnstile serverseitig verifizieren (gleiche API wie contact-handler).
function swy_wc_verify_turnstile(string $secret, string $token, string $ip): bool
{
    if ($token === '') {
        return false;
    }
    $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_POSTFIELDS     => http_build_query(['secret' => $secret, 'response' => $token, 'remoteip' => $ip]),
    ]);
    $body = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $http < 200 || $http >= 300) {
        error_log('[check-handler] Turnstile HTTP ' . $http);
        return false;
    }
    $data = json_decode((string) $body, true);
    return is_array($data) && (($data['success'] ?? false) === true);
}

// ─── Gate + Routing ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    swy_wc_json(['ok' => false, 'error' => 'method'], 405);
}

$ip      = swy_wc_client_ip((string) $trustedProxy);
$action  = (string) ($_POST['action'] ?? '');
$dataDir = __DIR__ . '/check-data';
@mkdir($dataDir . '/cache', 0755, true);
@mkdir($dataDir . '/logs', 0755, true);

switch ($action) {
    case 'analyze':
        swy_wc_analyze($ip, $dataDir, (string) $turnstileSecret, (string) $psiKey);
        // swy_wc_analyze beendet den Request immer selbst.
    case 'psi':
        swy_wc_json(['ok' => false, 'error' => 'psi_unavailable']); // Task 6 ersetzt diesen Zweig
    case 'report':
        swy_wc_json(['ok' => false, 'error' => 'server_error']);    // Task 7 ersetzt diesen Zweig
    default:
        swy_wc_json(['ok' => false, 'error' => 'invalid_action'], 400);
}

// ─── action=analyze ──────────────────────────────────────────────────────────
function swy_wc_analyze(string $ip, string $dataDir, string $turnstileSecret, string $psiKey): never
{
    swy_wc_rate_limit('an', 5, 600, $ip);

    if ($turnstileSecret !== '') {
        $token = (string) ($_POST['cf-turnstile-response'] ?? '');
        if (!swy_wc_verify_turnstile($turnstileSecret, $token, $ip)) {
            swy_wc_json(['ok' => false, 'error' => 'turnstile_failed']);
        }
    }

    $norm = swy_check_normalize_url((string) ($_POST['url'] ?? ''));
    if ($norm === null) {
        swy_wc_json(['ok' => false, 'error' => 'invalid_url']);
    }

    // Cache: identische URL innerhalb 1 h nicht neu analysieren.
    $cacheFile = $dataDir . '/cache/an_' . md5($norm) . '.json';
    if (is_file($cacheFile) && time() - filemtime($cacheFile) < 3600) {
        echo (string) file_get_contents($cacheFile);
        exit;
    }

    $g = swy_check_gather($norm);
    if (!$g['ok']) {
        swy_wc_json(['ok' => false, 'error' => (string) $g['error']]);
    }
    $res = swy_check_analyze($g['ctx']);

    $payload = [
        'ok'           => true,
        'score'        => $res['score'],
        'band'         => swy_check_band($res['score']),
        'finalUrl'     => $g['ctx']['finalUrl'],
        'checks'       => $res['checks'],
        'psiAvailable' => $psiKey !== '',
        'generatedAt'  => date('c'),
    ];
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        swy_wc_json(['ok' => false, 'error' => 'server_error']);
    }
    file_put_contents($cacheFile, $json, LOCK_EX);

    // Anonymes JSONL-Log (KEINE IP) — Quelle fuer manuelle Auswertung.
    $logLine = json_encode([
        't' => date('c'), 'url' => $g['ctx']['finalUrl'],
        'score' => $res['score'], 'band' => swy_check_band($res['score']),
    ], JSON_UNESCAPED_SLASHES) . "\n";
    file_put_contents($dataDir . '/logs/checks-' . date('Y-m') . '.jsonl', $logLine, FILE_APPEND | LOCK_EX);

    echo $json;
    exit;
}
```

- [ ] **Step 3: `public/config.php.example` ergänzen**

Nach dem `TURNSTILE_SECRET`-Doku-Block (vor den `define(`-Zeilen) diesen Doku-Absatz einfügen:

```php
 *
 *   PSI_API_KEY        — (Optional) Google-API-Key fuer PageSpeed Insights
 *                        (Website-Check, Performance-Karte). Kostenlos:
 *                        console.cloud.google.com → API «PageSpeed Insights API»
 *                        aktivieren → Anmeldedaten → API-Schluessel erstellen →
 *                        Schluessel auf die PSI-API einschraenken. Leer ⇒ die
 *                        Google-Karte wird im Widget einfach nicht angezeigt.
```

Und am Dateiende ergänzen:

```php
// define('PSI_API_KEY',     '');
```

- [ ] **Step 4: Lokal gegen `php -S` testen**

Terminal 1: `php -S localhost:8080 -t public`
Terminal 2 (ohne `config.php` ist Turnstile aus → analyze läuft):

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=analyze&url=https://example.com" | head -c 400`
Expected: `{"ok":true,"score":…,"checks":[…` (example.com scort tief — egal, Hauptsache Struktur stimmt).

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=analyze&url=http://127.0.0.1/"`
Expected: `{"ok":false,"error":"blocked_url"}`

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=analyze&url=::garbage::"`
Expected: `{"ok":false,"error":"invalid_url"}`

Run: `curl -s http://localhost:8080/check-handler.php`
Expected: HTTP 405, `{"ok":false,"error":"method"}` (mit `-i` prüfen).

Run (Rate-Limit): `for i in 1 2 3 4 5 6; do curl -s -o /dev/null -w "%{http_code} " -X POST http://localhost:8080/check-handler.php -d "action=analyze&url=https://example.com"; done; echo`
Expected: `200 200 200 200 200 429` (Cache macht Wiederholungen billig; der 6. ist geblockt).

Run (Cache-Hit): `curl -s -X POST http://localhost:8080/check-handler.php -d "action=analyze&url=https://example.com" -w "\n%{time_total}\n"` (nach Ablauf des Rate-Fensters oder Bucket-Datei in `%TEMP%/swissly_wc` löschen)
Expected: Antwortzeit deutlich < 1 s (kommt aus `check-data/cache/`).

Danach `.gitignore`-Check: `git status` darf `public/check-data/cache/` und `logs/` zeigen — diese NICHT committen. In `.gitignore` unter dem PHP-Block ergänzen:

```gitignore
# Website-Check Laufzeitdaten (nur .htaccess gehoert ins Repo)
public/check-data/*
!public/check-data/.htaccess
```

- [ ] **Step 5: Commit**

```bash
git add public/check-handler.php public/check-data/.htaccess public/config.php.example .gitignore
git commit -m "feat(check): Handler action=analyze mit Rate-Limit, Turnstile, Cache und Log

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 6: check-handler.php — action=psi (Google-Proxy mit 24-h-Cache)

**Files:**
- Modify: `public/check-handler.php`

**Interfaces:**
- Consumes: Analyze-Cache `an_<md5>.json` (Task 5), `$psiKey`.
- Produces: `POST action=psi&url=…` → `{"ok":true,"performance":42,"lcpMs":4210,"cls":0.31,"inpMs":null}` (`inpMs` kann `null` sein) oder `{"ok":false,"error":"psi_unavailable|not_analyzed|invalid_url"}`. Cache `psi_<md5>.json`, TTL 24 h.

- [ ] **Step 1: PSI-Zweig implementieren**

In `public/check-handler.php` den Platzhalter-Zweig

```php
    case 'psi':
        swy_wc_json(['ok' => false, 'error' => 'psi_unavailable']); // Task 6 ersetzt diesen Zweig
```

ersetzen durch:

```php
    case 'psi':
        swy_wc_psi($ip, $dataDir, (string) $psiKey);
        // beendet den Request selbst
```

und ans Dateiende anfügen:

```php
// ─── action=psi ───────────────────────────────────────────────────────────────
// Serverseitiger Proxy zur PageSpeed-Insights-API: der API-Key bleibt auf dem
// Server, das Ergebnis wird 24 h pro URL gecacht (Quota-Schutz). PSI laeuft nur
// fuer URLs, die bereits analysiert wurden (Analyze-Cache vorhanden).
function swy_wc_psi(string $ip, string $dataDir, string $psiKey): never
{
    swy_wc_rate_limit('psi', 10, 600, $ip);

    $norm = swy_check_normalize_url((string) ($_POST['url'] ?? ''));
    if ($norm === null) {
        swy_wc_json(['ok' => false, 'error' => 'invalid_url']);
    }
    if ($psiKey === '') {
        swy_wc_json(['ok' => false, 'error' => 'psi_unavailable']);
    }
    if (!is_file($dataDir . '/cache/an_' . md5($norm) . '.json')) {
        swy_wc_json(['ok' => false, 'error' => 'not_analyzed']);
    }

    $cacheFile = $dataDir . '/cache/psi_' . md5($norm) . '.json';
    if (is_file($cacheFile) && time() - filemtime($cacheFile) < 86400) {
        echo (string) file_get_contents($cacheFile);
        exit;
    }

    $api = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
        . '?url=' . rawurlencode($norm)
        . '&strategy=mobile&category=performance&key=' . rawurlencode($psiKey);
    $ch = curl_init($api);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 50, // PSI braucht oft 15–40 s
    ]);
    $body = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $http < 200 || $http >= 300) {
        error_log('[check-handler] PSI HTTP ' . $http);
        swy_wc_json(['ok' => false, 'error' => 'psi_unavailable']);
    }
    $data = json_decode((string) $body, true);
    $lr   = is_array($data) ? ($data['lighthouseResult'] ?? null) : null;
    if (!is_array($lr)) {
        swy_wc_json(['ok' => false, 'error' => 'psi_unavailable']);
    }

    $scoreRaw = $lr['categories']['performance']['score'] ?? null;
    $audits   = $lr['audits'] ?? [];
    $num      = static function (string $id) use ($audits): ?float {
        $v = $audits[$id]['numericValue'] ?? null;
        return is_numeric($v) ? (float) $v : null;
    };
    $lcp = $num('largest-contentful-paint');
    $cls = $num('cumulative-layout-shift');
    $inp = $num('interaction-to-next-paint');

    $payload = [
        'ok'          => true,
        'performance' => is_numeric($scoreRaw) ? (int) round(((float) $scoreRaw) * 100) : null,
        'lcpMs'       => $lcp !== null ? (int) round($lcp) : null,
        'cls'         => $cls !== null ? round($cls, 3) : null,
        'inpMs'       => $inp !== null ? (int) round($inp) : null,
    ];
    $json = (string) json_encode($payload, JSON_UNESCAPED_SLASHES);
    file_put_contents($cacheFile, $json, LOCK_EX);
    echo $json;
    exit;
}
```

- [ ] **Step 2: Lokal testen (ohne Key + Guards)**

`php -S localhost:8080 -t public` läuft weiter. Ohne `config.php` ist `PSI_API_KEY` leer:

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=psi&url=https://example.com"`
Expected: `{"ok":false,"error":"psi_unavailable"}`

Key-Pfad + not_analyzed-Guard testen: temporär `public/config.php` anlegen mit `<?php define('PSI_API_KEY', 'testkey-ungueltig');`:

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=psi&url=https://nie-analysiert-xyz.ch"`
Expected: `{"ok":false,"error":"not_analyzed"}`

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=psi&url=https://example.com"`
Expected: `{"ok":false,"error":"psi_unavailable"}` (Google lehnt den ungültigen Key ab → sauberes Fallback). Danach die temporäre `public/config.php` wieder LÖSCHEN (`rm public/config.php`) — sie ist gitignored, darf aber lokal keinen Müll hinterlassen. Der echte PSI-Erfolgspfad wird auf Staging mit echtem Key verifiziert (Task 13).

- [ ] **Step 3: Commit**

```bash
git add public/check-handler.php
git commit -m "feat(check): PSI-Proxy mit 24h-Cache und Quota-Schutz

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 7: check-handler.php — action=report (Notion-Lead + Mails)

**Files:**
- Create: `tests/php/report-labels.test.php` (Label-Vollständigkeit)
- Modify: `public/check-handler.php`

**Interfaces:**
- Consumes: Analyze-Cache (Task 5), `swy_check_gather`/`swy_check_analyze` (Fallback), Notion-/Mail-Config.
- Produces: `POST action=report&url=…&email=…&name=…&lang=de|en&company_url=` →
  `{"ok":true}` | `{"ok":false,"error":"invalid_email|invalid_url|…"}`. Nebenwirkungen: Notion-Lead (Quelle «Website-Check»), Mail an `CONTACT_MAIL_TO`, Report-Mail an Besucher.
  - `swy_wc_check_labels(string $lang): array` — Kurzlabels ALLER 19 Check-IDs für Mails (DE/EN); bewusste, kleine Text-Duplikation zum Frontend-Dict (Mails entstehen serverseitig).

- [ ] **Step 1: Fehlschlagenden Label-Test schreiben**

Create `tests/php/report-labels.test.php`:

```php
<?php
/**
 * Stellt sicher, dass die Mail-Labels im Handler ALLE Katalog-IDs abdecken.
 * Aufruf: php tests/php/report-labels.test.php
 */
declare(strict_types=1);

// Handler nicht ausfuehren, nur Funktionen laden:
define('SWY_WC_NO_RUN', true);
require __DIR__ . '/../../public/check-handler.php';

$ids   = array_keys(swy_check_catalog());
$fails = 0;
foreach (['de', 'en'] as $lang) {
    $labels = swy_wc_check_labels($lang);
    foreach ($ids as $id) {
        if (!isset($labels[$id]) || trim($labels[$id]) === '') {
            echo "FAIL  label fehlt: $lang/$id\n";
            $fails++;
        }
    }
    foreach (array_keys($labels) as $id) {
        if (!in_array($id, $ids, true)) {
            echo "FAIL  unbekannte id: $lang/$id\n";
            $fails++;
        }
    }
}
echo $fails === 0 ? "ok  alle labels vollstaendig (de+en)\n" : "$fails Fehler\n";
exit($fails === 0 ? 0 : 1);
```

Damit das funktioniert, braucht der Handler einen No-Run-Guard: in `public/check-handler.php` die Zeile

```php
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
```

ersetzen durch:

```php
if (defined('SWY_WC_NO_RUN')) {
    return; // Testmodus: nur Funktionsdefinitionen laden
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
```

(Der `header()`-Aufruf weiter oben läuft im CLI harmlos ins Leere.)

- [ ] **Step 2: Test laufen lassen — muss fehlschlagen**

Run: `php tests/php/report-labels.test.php`
Expected: Fatal error `swy_wc_check_labels` nicht definiert.

- [ ] **Step 3: Report-Zweig implementieren**

Routing-Platzhalter ersetzen:

```php
    case 'report':
        swy_wc_json(['ok' => false, 'error' => 'server_error']);    // Task 7 ersetzt diesen Zweig
```

durch:

```php
    case 'report':
        swy_wc_report($ip, $dataDir, (string) $notionToken, (string) $notionDbId, (string) $mailTo);
        // beendet den Request selbst
```

Ans Dateiende anfügen:

```php
// ─── Mail-Labels (Kurzbezeichnung pro Check-ID, fuer Report-Mails) ───────────
function swy_wc_check_labels(string $lang): array
{
    $de = [
        'https_redirect'         => 'HTTPS-Umleitung',
        'hsts'                   => 'HSTS-Sicherheitsheader',
        'x_content_type_options' => 'Content-Type-Schutz',
        'clickjacking'           => 'Clickjacking-Schutz',
        'referrer_policy'        => 'Referrer-Policy',
        'title'                  => 'Seitentitel',
        'meta_description'       => 'Meta-Beschreibung',
        'h1'                     => 'H1-Überschrift',
        'img_alt'                => 'Bild-Alternativtexte',
        'og_tags'                => 'Social-Media-Vorschau',
        'robots_sitemap'         => 'robots.txt & Sitemap',
        'viewport'               => 'Mobile Darstellung',
        'favicon'                => 'Favicon',
        'lang_attr'              => 'Sprachangabe',
        'compression'            => 'Komprimierung',
        'ttfb'                   => 'Antwortzeit',
        'html_size'              => 'Seitengrösse',
        'impressum'              => 'Impressum',
        'datenschutz'            => 'Datenschutzerklärung',
    ];
    $en = [
        'https_redirect'         => 'HTTPS redirect',
        'hsts'                   => 'HSTS security header',
        'x_content_type_options' => 'Content-type protection',
        'clickjacking'           => 'Clickjacking protection',
        'referrer_policy'        => 'Referrer policy',
        'title'                  => 'Page title',
        'meta_description'       => 'Meta description',
        'h1'                     => 'H1 heading',
        'img_alt'                => 'Image alt texts',
        'og_tags'                => 'Social media preview',
        'robots_sitemap'         => 'robots.txt & sitemap',
        'viewport'               => 'Mobile rendering',
        'favicon'                => 'Favicon',
        'lang_attr'              => 'Language attribute',
        'compression'            => 'Compression',
        'ttfb'                   => 'Response time',
        'html_size'              => 'Page size',
        'impressum'              => 'Legal notice',
        'datenschutz'            => 'Privacy policy',
    ];
    return $lang === 'en' ? $en : $de;
}

// ─── action=report ───────────────────────────────────────────────────────────
function swy_wc_report(string $ip, string $dataDir, string $notionToken, string $notionDbId, string $mailTo): never
{
    // Honeypot: Bots bekommen dieselbe Erfolgsantwort, aber keine Nebenwirkung.
    if (!empty($_POST['company_url'])) {
        swy_wc_json(['ok' => true]);
    }
    swy_wc_rate_limit('rp', 3, 600, $ip);

    $norm = swy_check_normalize_url((string) ($_POST['url'] ?? ''));
    if ($norm === null) {
        swy_wc_json(['ok' => false, 'error' => 'invalid_url']);
    }
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        swy_wc_json(['ok' => false, 'error' => 'invalid_email']);
    }
    $email = mb_substr($email, 0, 254, 'UTF-8');
    $name  = mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 200, 'UTF-8');
    $lang  = (($_POST['lang'] ?? '') === 'en') ? 'en' : 'de';

    // Ergebnis aus dem Analyze-Cache — dem Client-Payload wird NICHT vertraut.
    $cacheFile = $dataDir . '/cache/an_' . md5($norm) . '.json';
    $result    = null;
    if (is_file($cacheFile) && time() - filemtime($cacheFile) < 3600) {
        $result = json_decode((string) file_get_contents($cacheFile), true);
    }
    if (!is_array($result)) {
        $g = swy_check_gather($norm);
        if (!$g['ok']) {
            swy_wc_json(['ok' => false, 'error' => (string) $g['error']]);
        }
        $res    = swy_check_analyze($g['ctx']);
        $result = [
            'score' => $res['score'], 'band' => swy_check_band($res['score']),
            'finalUrl' => $g['ctx']['finalUrl'], 'checks' => $res['checks'],
        ];
    }

    $score    = (int) ($result['score'] ?? 0);
    $finalUrl = (string) ($result['finalUrl'] ?? $norm);
    $host     = (string) (parse_url($finalUrl, PHP_URL_HOST) ?: $finalUrl);

    // Top-3-Befunde: fails nach Katalog-Gewicht absteigend.
    $catalog = swy_check_catalog();
    $fails   = array_values(array_filter((array) ($result['checks'] ?? []), static fn(array $c): bool => ($c['status'] ?? '') === 'fail'));
    usort($fails, static fn(array $a, array $b): int => ($catalog[$b['id']][1] ?? 0) <=> ($catalog[$a['id']][1] ?? 0));
    $labels = swy_wc_check_labels($lang);
    $top    = array_map(static fn(array $c): string => $labels[$c['id']] ?? $c['id'], array_slice($fails, 0, 3));
    $topDe  = array_map(static fn(array $c): string => swy_wc_check_labels('de')[$c['id']] ?? $c['id'], array_slice($fails, 0, 3));

    // 1) Notion-Lead (non-blocking, Muster wie contact-handler)
    if ($notionToken !== '' && $notionDbId !== '') {
        $payload = [
            'parent'     => ['database_id' => $notionDbId],
            'properties' => [
                'Lead'          => ['title' => [['text' => ['content' => $name !== '' ? $name : $host]]]],
                'E-Mail'        => ['email' => $email],
                'Nachricht'     => ['rich_text' => [['text' => ['content' =>
                    'Website-Check für ' . $finalUrl . ' — Score ' . $score . '/100'
                    . ($topDe !== [] ? "\nTop-Befunde: " . implode(', ', $topDe) : ''),
                ]]]],
                'Status'        => ['select' => ['name' => 'Neu']],
                'Quelle'        => ['select' => ['name' => 'Website-Check']],
                'Eingangsdatum' => ['date' => ['start' => date('c')]],
                'Notizen'       => ['rich_text' => [['text' => ['content' => 'Sprache: ' . $lang . ' · IP: ' . $ip]]]],
            ],
        ];
        $ch = curl_init('https://api.notion.com/v1/pages');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $notionToken,
                'Notion-Version: 2022-06-28',
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => (string) json_encode($payload),
        ]);
        $resp = curl_exec($ch);
        if ($resp === false) {
            error_log('[check-handler] Notion curl_exec failed: ' . curl_error($ch));
        } else {
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($code < 200 || $code >= 300) {
                error_log('[check-handler] Notion API HTTP ' . $code . ': ' . $resp);
            }
        }
        curl_close($ch);
    }

    $mailHeaders = implode("\r\n", [
        'From: noreply@swisslyit.ch',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: PHP/' . PHP_VERSION,
    ]);
    $enc = static fn(string $s): string => '=?UTF-8?B?' . base64_encode($s) . '?=';

    // 2) Interne Benachrichtigung
    if ($mailTo !== '') {
        $body = implode("\n", [
            'Neuer Website-Check-Lead via swisslyit.ch',
            str_repeat('─', 45),
            'Website:  ' . $finalUrl,
            'Score:    ' . $score . '/100',
            'Top-Befunde: ' . ($topDe !== [] ? implode(', ', $topDe) : '—'),
            'Name:     ' . ($name !== '' ? $name : '—'),
            'E-Mail:   ' . $email,
            'Sprache:  ' . $lang,
            '',
            'IP:   ' . $ip,
            'Zeit: ' . date('d.m.Y H:i:s T'),
        ]);
        if (mail($mailTo, $enc('[Swissly] Website-Check-Lead: ' . $host . ' (' . $score . '/100)'), $body, $mailHeaders . "\r\nReply-To: " . $email) === false) {
            error_log('[check-handler] mail() intern fehlgeschlagen');
        }
    }

    // 3) Report-Mail an den Besucher (DE/EN)
    $cta = $lang === 'en' ? 'https://swisslyit.ch/en/erstgespraech/' : 'https://swisslyit.ch/erstgespraech/';
    if ($lang === 'en') {
        $subject = 'Your website check: ' . $host . ' — ' . $score . '/100';
        $body    = implode("\n", [
            'Hello' . ($name !== '' ? ' ' . $name : '') . ',',
            '',
            'Thank you for using the Swissly website check.',
            '',
            'Result for ' . $finalUrl . ': ' . $score . '/100 points.',
            $top !== [] ? 'Biggest improvement areas: ' . implode(', ', $top) . '.' : 'No critical findings — nice!',
            '',
            'This is an automated analysis and no legal advice. In a free intro',
            'call we are happy to walk you through the findings and what they',
            'mean for your business: ' . $cta,
            '',
            'Best regards',
            'Swissly IT Solutions, Ebikon LU',
            'info@swisslyit.ch · https://swisslyit.ch',
        ]);
    } else {
        $subject = 'Ihr Website-Check: ' . $host . ' — ' . $score . '/100';
        $body    = implode("\n", [
            'Guten Tag' . ($name !== '' ? ' ' . $name : '') . ',',
            '',
            'Danke, dass Sie den Swissly Website-Check genutzt haben.',
            '',
            'Ergebnis für ' . $finalUrl . ': ' . $score . '/100 Punkten.',
            $top !== [] ? 'Grösste Verbesserungspotenziale: ' . implode(', ', $top) . '.' : 'Keine kritischen Befunde — sehr gut!',
            '',
            'Dies ist eine automatisierte Analyse und keine Rechtsberatung.',
            'In einem kostenlosen Erstgespräch erklären wir Ihnen gerne, was die',
            'Befunde für Ihren Betrieb bedeuten: ' . $cta,
            '',
            'Freundliche Grüsse',
            'Swissly IT Solutions, Ebikon LU',
            'info@swisslyit.ch · https://swisslyit.ch',
        ]);
    }
    if (mail($email, $enc($subject), $body, $mailHeaders) === false) {
        error_log('[check-handler] Report-Mail an Besucher fehlgeschlagen');
    }

    swy_wc_json(['ok' => true]);
}
```

- [ ] **Step 4: Tests laufen lassen**

Run: `php tests/php/report-labels.test.php`
Expected: `ok  alle labels vollstaendig (de+en)`, Exit 0.

Run: `php tests/php/run-tests.php`
Expected: weiterhin 0 Fehler.

Lokale HTTP-Prüfung (`php -S localhost:8080 -t public`; ohne config.php sind Notion/Mails aus, `mail()` schlägt unter Windows ins Leere — Fehlerlog ist ok):

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=report&url=https://example.com&email=kein-mail-format"`
Expected: `{"ok":false,"error":"invalid_email"}`

Run: `curl -s -X POST http://localhost:8080/check-handler.php -d "action=report&url=https://example.com&email=test@example.ch&lang=de"`
Expected: `{"ok":true}` (nutzt den Analyze-Cache von Task 5; sonst Re-Analyse).

Run (Honeypot): `curl -s -X POST http://localhost:8080/check-handler.php -d "action=report&url=https://example.com&email=bot@x.ch&company_url=spam"`
Expected: `{"ok":true}` sofort (keine Analyse, keine Mails).

- [ ] **Step 5: Commit**

```bash
git add public/check-handler.php tests/php/report-labels.test.php
git commit -m "feat(check): action=report — Notion-Lead, interne Mail und Besucher-Report

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 8: Frontend-Dictionaries DE/EN + vitest (TDD)

**Files:**
- Create: `src/data/websiteCheck.ts`
- Create: `src/data/en/websiteCheck.ts`
- Modify: `src/i18n/ui.ts`
- Create: `tests/website-check-data.test.ts`

**Interfaces:**
- Consumes: Check-IDs/Kategorien/Fehlercodes aus den Global Constraints (= `swy_check_catalog()`-Kontrakt).
- Produces (Widget Task 9 nutzt exakt diese Namen):
  - `CHECK_IDS: readonly CheckId[]`, `type CheckId`, `type CategoryId`, `CATEGORY_ORDER: CategoryId[]`, `CHECK_CATEGORY: Record<CheckId, CategoryId>`
  - `interface CheckCopy { label; ok; warn; fail; recommendation }` — `ok/warn/fail`-Texte dürfen `{platzhalter}` aus dem `value`-Objekt des Handlers enthalten.
  - `interface WebsiteCheckDict { categories; checks; errors; bands; ui }`
  - `websiteCheckDe: WebsiteCheckDict` (in `src/data/websiteCheck.ts`), `websiteCheckEn: WebsiteCheckDict` (in `src/data/en/websiteCheck.ts`)
  - `fillTemplate(text: string, value: Record<string, unknown>): string` — ersetzt `{key}`; Arrays werden mit `', '` verbunden.
  - `ui.ts`: Keys `nav.websiteCheck` (DE «Website-Check», EN «Website check»).

- [ ] **Step 1: Fehlschlagenden vitest schreiben**

Create `tests/website-check-data.test.ts`:

```ts
import { describe, expect, it } from 'vitest';
import {
  CHECK_IDS,
  CHECK_CATEGORY,
  CATEGORY_ORDER,
  fillTemplate,
  websiteCheckDe,
} from '../src/data/websiteCheck';
import { websiteCheckEn } from '../src/data/en/websiteCheck';
import { t } from '../src/i18n/ui';

const ERROR_CODES = [
  'invalid_url', 'blocked_url', 'dns_error', 'unreachable', 'timeout', 'not_html',
  'rate_limited', 'turnstile_failed', 'server_error', 'psi_unavailable', 'not_analyzed',
  'invalid_email', 'invalid_action', 'method',
] as const;

describe('websiteCheck dictionaries', () => {
  it('has 19 check ids and a category for each', () => {
    expect(CHECK_IDS).toHaveLength(19);
    expect(CHECK_IDS[0]).toBe('https_redirect');
    expect(CHECK_IDS[18]).toBe('datenschutz');
    for (const id of CHECK_IDS) expect(CATEGORY_ORDER).toContain(CHECK_CATEGORY[id]);
  });

  for (const [name, dict] of [
    ['de', websiteCheckDe],
    ['en', websiteCheckEn],
  ] as const) {
    it(`${name}: covers every check, error code, band and category`, () => {
      for (const id of CHECK_IDS) {
        const c = dict.checks[id];
        expect(c, `checks.${id}`).toBeDefined();
        for (const k of ['label', 'ok', 'warn', 'fail', 'recommendation'] as const) {
          expect(c[k], `checks.${id}.${k}`).toBeTruthy();
        }
      }
      for (const code of ERROR_CODES) expect(dict.errors[code], `errors.${code}`).toBeTruthy();
      for (const b of ['good', 'mid', 'low'] as const) {
        expect(dict.bands[b].title).toBeTruthy();
        expect(dict.bands[b].text).toBeTruthy();
      }
      for (const cat of CATEGORY_ORDER) expect(dict.categories[cat]).toBeTruthy();
    });
  }

  it('de and en expose identical ui keys', () => {
    expect(Object.keys(websiteCheckEn.ui).sort()).toEqual(Object.keys(websiteCheckDe.ui).sort());
  });

  it('fillTemplate replaces placeholders and joins arrays', () => {
    expect(fillTemplate('Bei {missing} von {total} Bildern', { missing: 3, total: 5 })).toBe(
      'Bei 3 von 5 Bildern',
    );
    expect(fillTemplate('Fehlt: {missing}', { missing: ['og:title', 'og:image'] })).toBe(
      'Fehlt: og:title, og:image',
    );
    expect(fillTemplate('ohne platzhalter', {})).toBe('ohne platzhalter');
  });

  it('nav.websiteCheck exists in both languages', () => {
    expect(t('de', 'nav.websiteCheck')).toBe('Website-Check');
    expect(t('en', 'nav.websiteCheck')).toBe('Website check');
  });
});
```

- [ ] **Step 2: Laufen lassen — muss fehlschlagen**

Run: `npx vitest run tests/website-check-data.test.ts`
Expected: FAIL (Module nicht gefunden).

- [ ] **Step 3: DE-Dictionary anlegen**

Create `src/data/websiteCheck.ts`:

```ts
// Website-Check — DE-Dictionary + geteilte Typen/Konstanten.
// KONTRAKT: CHECK_IDS/CHECK_CATEGORY muessen swy_check_catalog() in
// public/check-lib.php exakt spiegeln (IDs UND Reihenfolge).
// Der PHP-Handler liefert nur {id, status, value} — ALLE sichtbaren Texte
// stehen hier (DE) bzw. in src/data/en/websiteCheck.ts (EN).

export const CHECK_IDS = [
  'https_redirect',
  'hsts',
  'x_content_type_options',
  'clickjacking',
  'referrer_policy',
  'title',
  'meta_description',
  'h1',
  'img_alt',
  'og_tags',
  'robots_sitemap',
  'viewport',
  'favicon',
  'lang_attr',
  'compression',
  'ttfb',
  'html_size',
  'impressum',
  'datenschutz',
] as const;

export type CheckId = (typeof CHECK_IDS)[number];
export type CategoryId = 'security' | 'seo' | 'technik' | 'mobile' | 'recht';
export type CheckStatus = 'ok' | 'warn' | 'fail';

export const CATEGORY_ORDER: CategoryId[] = ['security', 'seo', 'technik', 'mobile', 'recht'];

export const CHECK_CATEGORY: Record<CheckId, CategoryId> = {
  https_redirect: 'security',
  hsts: 'security',
  x_content_type_options: 'security',
  clickjacking: 'security',
  referrer_policy: 'security',
  title: 'seo',
  meta_description: 'seo',
  h1: 'seo',
  img_alt: 'seo',
  og_tags: 'seo',
  robots_sitemap: 'seo',
  viewport: 'mobile',
  favicon: 'technik',
  lang_attr: 'technik',
  compression: 'technik',
  ttfb: 'technik',
  html_size: 'technik',
  impressum: 'recht',
  datenschutz: 'recht',
};

export interface CheckCopy {
  label: string;
  ok: string;
  warn: string;
  fail: string;
  recommendation: string;
}

export interface ScoreBandCopy {
  title: string;
  text: string;
}

export interface WebsiteCheckDict {
  categories: Record<CategoryId, string>;
  checks: Record<CheckId, CheckCopy>;
  errors: Record<string, string>;
  bands: Record<'good' | 'mid' | 'low', ScoreBandCopy>;
  ui: Record<string, string>;
}

/** Ersetzt {key} durch value[key]; Arrays werden mit ', ' verbunden. */
export function fillTemplate(text: string, value: Record<string, unknown>): string {
  return text.replace(/\{(\w+)\}/g, (_, key: string) => {
    const v = value?.[key];
    if (v === undefined || v === null) return '';
    return Array.isArray(v) ? v.join(', ') : String(v);
  });
}

export const websiteCheckDe: WebsiteCheckDict = {
  categories: {
    security: 'Sicherheit',
    seo: 'SEO & Sichtbarkeit',
    technik: 'Technik & Performance',
    mobile: 'Mobile',
    recht: 'Recht (Schweiz)',
  },
  checks: {
    https_redirect: {
      label: 'HTTPS-Verschlüsselung',
      ok: 'Ihre Website erzwingt die verschlüsselte Verbindung.',
      warn: 'HTTPS ist aktiv, aber die unverschlüsselte Version leitet nicht weiter.',
      fail: 'Ihre Website ist ohne Verschlüsselung erreichbar.',
      recommendation:
        'Richten Sie eine automatische Umleitung auf https:// ein — Browser markieren unverschlüsselte Seiten als «Nicht sicher», und Google stuft sie ab.',
    },
    hsts: {
      label: 'HSTS-Sicherheitsheader',
      ok: 'Browser werden angewiesen, nur verschlüsselt zu verbinden.',
      warn: 'HSTS ist unvollständig konfiguriert.',
      fail: 'Der HSTS-Header fehlt.',
      recommendation:
        'Mit dem Strict-Transport-Security-Header verbinden Browser Ihre Seite nur noch verschlüsselt — ein kleiner Eintrag mit grosser Schutzwirkung.',
    },
    x_content_type_options: {
      label: 'Content-Type-Schutz',
      ok: 'Browser können Dateitypen nicht umdeuten (nosniff aktiv).',
      warn: 'Der Content-Type-Schutz ist unvollständig.',
      fail: 'Der Schutz gegen Content-Type-Sniffing fehlt.',
      recommendation:
        'Der Header X-Content-Type-Options: nosniff verhindert, dass Browser Dateien falsch interpretieren — eine Standard-Absicherung, die hier fehlt.',
    },
    clickjacking: {
      label: 'Clickjacking-Schutz',
      ok: 'Ihre Seite kann nicht unsichtbar in fremde Seiten eingebettet werden.',
      warn: 'Der Einbettungsschutz ist unvollständig.',
      fail: 'Ihre Seite kann in fremde Seiten eingebettet werden (Clickjacking).',
      recommendation:
        'Mit X-Frame-Options oder einer Content-Security-Policy verhindern Sie, dass Betrüger Ihre Seite in täuschende Overlays einbetten.',
    },
    referrer_policy: {
      label: 'Referrer-Policy',
      ok: 'Weitergabe von Besucherdaten an Drittseiten ist geregelt.',
      warn: 'Die Referrer-Policy ist unvollständig.',
      fail: 'Es ist nicht geregelt, welche Daten beim Klick auf Links an Dritte gehen.',
      recommendation:
        'Eine Referrer-Policy legt fest, wie viel über Ihre Besucher an verlinkte Seiten weitergegeben wird — datenschutzfreundlich und schnell eingerichtet.',
    },
    title: {
      label: 'Seitentitel',
      ok: 'Der Seitentitel ist vorhanden und hat eine gute Länge ({len} Zeichen).',
      warn: 'Der Seitentitel hat keine ideale Länge ({len} Zeichen).',
      fail: 'Der Seitentitel fehlt.',
      recommendation:
        'Der Titel ist die Überschrift Ihres Google-Eintrags: 10–60 Zeichen, mit Ihrem Angebot und Ihrer Region — er entscheidet mit, wer klickt.',
    },
    meta_description: {
      label: 'Meta-Beschreibung',
      ok: 'Die Beschreibung für Suchmaschinen ist vorhanden ({len} Zeichen).',
      warn: 'Die Beschreibung hat keine ideale Länge ({len} Zeichen).',
      fail: 'Die Beschreibung für Suchmaschinen fehlt.',
      recommendation:
        'Die Meta-Beschreibung ist Ihr Werbetext im Google-Ergebnis (50–160 Zeichen). Ohne sie zeigt Google zufällige Textfetzen Ihrer Seite.',
    },
    h1: {
      label: 'Hauptüberschrift (H1)',
      ok: 'Die Seite hat genau eine Hauptüberschrift.',
      warn: 'Die Seite hat {count} Hauptüberschriften statt einer.',
      fail: 'Die Hauptüberschrift (H1) fehlt.',
      recommendation:
        'Genau eine H1 pro Seite hilft Google und Ihren Besuchern zu verstehen, worum es geht — sie sollte Ihr wichtigstes Angebot benennen.',
    },
    img_alt: {
      label: 'Bild-Alternativtexte',
      ok: 'Alle Bilder haben Alternativtexte.',
      warn: 'Bei {missing} von {total} Bildern fehlt der Alternativtext.',
      fail: 'Bei {missing} von {total} Bildern fehlt der Alternativtext.',
      recommendation:
        'Alternativtexte machen Bilder für Google auffindbar (Bildersuche!) und Ihre Seite für Menschen mit Sehbehinderung zugänglich.',
    },
    og_tags: {
      label: 'Social-Media-Vorschau',
      ok: 'Beim Teilen auf WhatsApp/LinkedIn erscheint eine saubere Vorschau.',
      warn: 'Die Social-Media-Vorschau ist unvollständig (fehlt: {missing}).',
      fail: 'Beim Teilen Ihrer Seite erscheint keine Vorschau mit Bild und Titel.',
      recommendation:
        'Mit Open-Graph-Tags sieht Ihr Link auf WhatsApp, LinkedIn & Co. professionell aus — mit Bild, Titel und Beschreibung statt nacktem Link.',
    },
    robots_sitemap: {
      label: 'robots.txt & Sitemap',
      ok: 'Suchmaschinen finden Wegweiser und Inhaltsverzeichnis Ihrer Website.',
      warn: 'Die robots.txt existiert, verweist aber auf keine Sitemap.',
      fail: 'Die robots.txt fehlt oder ist nicht erreichbar.',
      recommendation:
        'robots.txt und Sitemap sind das Inhaltsverzeichnis für Google — ohne sie werden neue Seiten langsamer oder gar nicht gefunden.',
    },
    viewport: {
      label: 'Mobile Darstellung',
      ok: 'Die Seite ist für Smartphones konfiguriert.',
      warn: 'Die Mobile-Konfiguration ist unvollständig.',
      fail: 'Die Seite ist nicht für Smartphones konfiguriert.',
      recommendation:
        'Ohne Viewport-Angabe quetschen Smartphones Ihre Seite auf Desktop-Breite — über die Hälfte Ihrer Besucher kommt aber mobil. Google bewertet mobilfreundliche Seiten besser.',
    },
    favicon: {
      label: 'Favicon',
      ok: 'Ihr Logo erscheint im Browser-Tab.',
      warn: 'Es wurde kein Favicon gefunden.',
      fail: 'Es wurde kein Favicon gefunden.',
      recommendation:
        'Das kleine Symbol im Browser-Tab und in den Lesezeichen ist Ihr Wiedererkennungszeichen — ohne wirkt die Seite unfertig.',
    },
    lang_attr: {
      label: 'Sprachangabe',
      ok: 'Die Sprache der Seite ist technisch deklariert.',
      warn: 'Die Sprachangabe ist unvollständig.',
      fail: 'Die Sprache der Seite ist nicht deklariert.',
      recommendation:
        'Das lang-Attribut sagt Google und Vorlesesoftware, in welcher Sprache Ihre Seite ist — wichtig für Suchresultate in der richtigen Region.',
    },
    compression: {
      label: 'Komprimierung',
      ok: 'Ihre Seite wird komprimiert ausgeliefert ({encoding}).',
      warn: 'Die Komprimierung ist nicht optimal.',
      fail: 'Ihre Seite wird unkomprimiert ausgeliefert.',
      recommendation:
        'Mit gzip/Brotli-Komprimierung lädt Ihre Seite typischerweise 60–80 % schneller — meist nur eine Server-Einstellung.',
    },
    ttfb: {
      label: 'Antwortzeit',
      ok: 'Ihr Server antwortet schnell ({ms} ms).',
      warn: 'Ihr Server antwortet spürbar langsam ({ms} ms).',
      fail: 'Ihr Server antwortet sehr langsam ({ms} ms).',
      recommendation:
        'Jede Sekunde Ladezeit kostet Besucher. Häufige Ursachen: überlastetes Billig-Hosting oder fehlendes Caching — beides lösbar.',
    },
    html_size: {
      label: 'Seitengrösse',
      ok: 'Die Seite ist angenehm schlank ({kb} KB).',
      warn: 'Die Seite ist recht gross ({kb} KB).',
      fail: 'Die Seite ist sehr gross ({kb} KB).',
      recommendation:
        'Grosse Seiten laden langsam — besonders im Mobilfunknetz. Oft stecken unoptimierte Baukasten-Themes oder eingebettete Inhalte dahinter.',
    },
    impressum: {
      label: 'Impressum',
      ok: 'Ein Impressum ist verlinkt.',
      warn: 'Das Impressum ist schwer auffindbar.',
      fail: 'Es wurde kein Impressum-Link gefunden.',
      recommendation:
        'In der Schweiz ist ein Impressum für geschäftliche Websites Pflicht (UWG Art. 3) — fehlt es, drohen Abmahnungen und es wirkt unseriös.',
    },
    datenschutz: {
      label: 'Datenschutzerklärung',
      ok: 'Eine Datenschutzerklärung ist verlinkt.',
      warn: 'Die Datenschutzerklärung ist schwer auffindbar.',
      fail: 'Es wurde kein Link zur Datenschutzerklärung gefunden.',
      recommendation:
        'Das revidierte Schweizer Datenschutzgesetz (DSG) verlangt eine Datenschutzerklärung, sobald Sie Personendaten bearbeiten — praktisch jede Website tut das.',
    },
  },
  errors: {
    invalid_url: 'Das sieht nicht nach einer gültigen Website-Adresse aus. Beispiel: www.ihrefirma.ch',
    blocked_url: 'Diese Adresse können wir aus Sicherheitsgründen nicht prüfen.',
    dns_error: 'Diese Domain konnten wir nicht finden. Stimmt die Schreibweise?',
    unreachable: 'Die Website hat nicht geantwortet. Ist sie gerade offline?',
    timeout: 'Die Website hat zu lange nicht geantwortet. Versuchen Sie es gleich nochmals.',
    not_html: 'Unter dieser Adresse liegt keine Webseite (kein HTML).',
    rate_limited: 'Zu viele Checks in kurzer Zeit. Bitte warten Sie ein paar Minuten.',
    turnstile_failed: 'Der Spam-Schutz konnte nicht bestätigt werden. Bitte laden Sie die Seite neu.',
    server_error: 'Da ist etwas schiefgelaufen. Bitte versuchen Sie es später nochmals.',
    psi_unavailable: 'Der Google-Performance-Test ist momentan nicht verfügbar.',
    not_analyzed: 'Bitte starten Sie zuerst den Website-Check.',
    invalid_email: 'Bitte geben Sie eine gültige E-Mail-Adresse an.',
    invalid_action: 'Ungültige Anfrage.',
    method: 'Ungültige Anfrage.',
  },
  bands: {
    good: {
      title: 'Solide Basis',
      text: 'Ihre Website ist gut aufgestellt. Die verbleibenden Punkte holen das letzte Potenzial heraus.',
    },
    mid: {
      title: 'Gut, mit klaren Potenzialen',
      text: 'Das Fundament steht, aber Sie verschenken Sichtbarkeit und Vertrauen. Die Befunde unten zeigen, wo.',
    },
    low: {
      title: 'Deutlicher Handlungsbedarf',
      text: 'Ihre Website hält Sie aktuell zurück — bei Google, bei der Sicherheit oder auf dem Handy. Die gute Nachricht: alles unten ist lösbar.',
    },
  },
  ui: {
    urlLabel: 'Adresse Ihrer Website',
    urlPlaceholder: 'www.ihrefirma.ch',
    submit: 'Website prüfen',
    running: 'Wir prüfen Ihre Website …',
    progressOf: 'Prüfe',
    scoreOf: 'von 100 Punkten',
    resultFor: 'Ergebnis für',
    psiTitle: 'Google-Performance (mobil)',
    psiLoading: 'Google misst Ihre Ladezeit … das dauert bis zu 40 Sekunden.',
    psiScoreLabel: 'Performance-Score',
    psiLcp: 'Grösstes Element sichtbar (LCP)',
    psiCls: 'Layout-Stabilität (CLS)',
    psiInp: 'Reaktionszeit (INP)',
    reportTitle: 'Detaillierten Report per E-Mail erhalten',
    reportText:
      'Wir senden Ihnen die Auswertung mit allen Empfehlungen zu — und melden uns persönlich, falls Sie Fragen haben.',
    emailLabel: 'E-Mail',
    nameLabel: 'Name / Firma (optional)',
    reportSubmit: 'Report anfordern',
    reportSuccess: 'Danke! Der Report ist unterwegs in Ihr Postfach.',
    reportConsent: 'Mit dem Absenden stimmen Sie der Verarbeitung gemäss Datenschutzerklärung zu.',
    ctaTitle: 'Möchten Sie die Befunde besprechen?',
    ctaButton: 'Kostenloses Erstgespräch',
    retry: 'Nochmals versuchen',
    checkAnother: 'Weitere Website prüfen',
    disclaimer:
      'Automatisierte Analyse der Startseite. Ersetzt keine vollständige Prüfung und keine Rechtsberatung.',
  },
};
```

- [ ] **Step 4: EN-Dictionary anlegen**

Create `src/data/en/websiteCheck.ts` — importiert die Typen aus dem DE-Modul (Typparität wird so schon beim Build erzwungen):

```ts
// Website-Check — EN dictionary. Shape MUST match websiteCheckDe (enforced via
// the WebsiteCheckDict type + tests/website-check-data.test.ts).
import type { WebsiteCheckDict } from '../websiteCheck';

export const websiteCheckEn: WebsiteCheckDict = {
  categories: {
    security: 'Security',
    seo: 'SEO & visibility',
    technik: 'Tech & performance',
    mobile: 'Mobile',
    recht: 'Legal (Switzerland)',
  },
  checks: {
    https_redirect: {
      label: 'HTTPS encryption',
      ok: 'Your website enforces the encrypted connection.',
      warn: 'HTTPS is active, but the unencrypted version does not redirect.',
      fail: 'Your website is reachable without encryption.',
      recommendation:
        'Set up an automatic redirect to https:// — browsers mark unencrypted pages as "Not secure", and Google ranks them lower.',
    },
    hsts: {
      label: 'HSTS security header',
      ok: 'Browsers are instructed to connect encrypted only.',
      warn: 'HSTS is configured incompletely.',
      fail: 'The HSTS header is missing.',
      recommendation:
        'With the Strict-Transport-Security header, browsers only ever connect to your site encrypted — a one-line setting with a big impact.',
    },
    x_content_type_options: {
      label: 'Content-type protection',
      ok: 'Browsers cannot reinterpret file types (nosniff active).',
      warn: 'Content-type protection is incomplete.',
      fail: 'Protection against content-type sniffing is missing.',
      recommendation:
        'The X-Content-Type-Options: nosniff header stops browsers from misinterpreting files — a standard hardening measure that is missing here.',
    },
    clickjacking: {
      label: 'Clickjacking protection',
      ok: 'Your page cannot be embedded invisibly into other sites.',
      warn: 'Embedding protection is incomplete.',
      fail: 'Your page can be embedded into other sites (clickjacking).',
      recommendation:
        'X-Frame-Options or a Content-Security-Policy prevents fraudsters from embedding your site in deceptive overlays.',
    },
    referrer_policy: {
      label: 'Referrer policy',
      ok: 'What visitor data is passed to third-party sites is regulated.',
      warn: 'The referrer policy is incomplete.',
      fail: 'It is not regulated what data is passed to third parties when clicking links.',
      recommendation:
        'A referrer policy defines how much information about your visitors is shared with linked sites — privacy-friendly and quickly configured.',
    },
    title: {
      label: 'Page title',
      ok: 'The page title is present and has a good length ({len} characters).',
      warn: 'The page title does not have an ideal length ({len} characters).',
      fail: 'The page title is missing.',
      recommendation:
        'The title is the headline of your Google listing: 10–60 characters, naming your offer and region — it decides who clicks.',
    },
    meta_description: {
      label: 'Meta description',
      ok: 'The search-engine description is present ({len} characters).',
      warn: 'The description does not have an ideal length ({len} characters).',
      fail: 'The search-engine description is missing.',
      recommendation:
        'The meta description is your ad copy in the Google result (50–160 characters). Without it, Google shows random text snippets from your page.',
    },
    h1: {
      label: 'Main heading (H1)',
      ok: 'The page has exactly one main heading.',
      warn: 'The page has {count} main headings instead of one.',
      fail: 'The main heading (H1) is missing.',
      recommendation:
        'Exactly one H1 per page helps Google and your visitors understand what it is about — it should name your key offer.',
    },
    img_alt: {
      label: 'Image alt texts',
      ok: 'All images have alternative texts.',
      warn: '{missing} of {total} images are missing alt text.',
      fail: '{missing} of {total} images are missing alt text.',
      recommendation:
        'Alt texts make images findable for Google (image search!) and your site accessible to people with visual impairments.',
    },
    og_tags: {
      label: 'Social media preview',
      ok: 'Sharing on WhatsApp/LinkedIn shows a clean preview.',
      warn: 'The social media preview is incomplete (missing: {missing}).',
      fail: 'Sharing your page shows no preview with image and title.',
      recommendation:
        'With Open Graph tags your link looks professional on WhatsApp, LinkedIn & co. — image, title and description instead of a bare link.',
    },
    robots_sitemap: {
      label: 'robots.txt & sitemap',
      ok: 'Search engines find signposts and a table of contents for your site.',
      warn: 'robots.txt exists but references no sitemap.',
      fail: 'robots.txt is missing or unreachable.',
      recommendation:
        'robots.txt and a sitemap are the table of contents for Google — without them, new pages get found late or not at all.',
    },
    viewport: {
      label: 'Mobile rendering',
      ok: 'The page is configured for smartphones.',
      warn: 'The mobile configuration is incomplete.',
      fail: 'The page is not configured for smartphones.',
      recommendation:
        'Without a viewport declaration, phones squeeze your page to desktop width — yet more than half of your visitors are mobile. Google ranks mobile-friendly pages higher.',
    },
    favicon: {
      label: 'Favicon',
      ok: 'Your logo appears in the browser tab.',
      warn: 'No favicon was found.',
      fail: 'No favicon was found.',
      recommendation:
        'The small icon in the browser tab and bookmarks is your recognition mark — without it the site looks unfinished.',
    },
    lang_attr: {
      label: 'Language attribute',
      ok: 'The page language is technically declared.',
      warn: 'The language declaration is incomplete.',
      fail: 'The page language is not declared.',
      recommendation:
        'The lang attribute tells Google and screen readers what language your page is in — important for search results in the right region.',
    },
    compression: {
      label: 'Compression',
      ok: 'Your page is delivered compressed ({encoding}).',
      warn: 'Compression is not optimal.',
      fail: 'Your page is delivered uncompressed.',
      recommendation:
        'With gzip/Brotli compression your page typically loads 60–80% faster — usually just a server setting.',
    },
    ttfb: {
      label: 'Response time',
      ok: 'Your server responds quickly ({ms} ms).',
      warn: 'Your server responds noticeably slowly ({ms} ms).',
      fail: 'Your server responds very slowly ({ms} ms).',
      recommendation:
        'Every second of loading time costs visitors. Common causes: overloaded budget hosting or missing caching — both fixable.',
    },
    html_size: {
      label: 'Page size',
      ok: 'The page is pleasantly lean ({kb} KB).',
      warn: 'The page is quite large ({kb} KB).',
      fail: 'The page is very large ({kb} KB).',
      recommendation:
        'Large pages load slowly — especially on mobile networks. Often caused by unoptimised site-builder themes or embedded content.',
    },
    impressum: {
      label: 'Legal notice',
      ok: 'A legal notice is linked.',
      warn: 'The legal notice is hard to find.',
      fail: 'No legal notice link was found.',
      recommendation:
        'In Switzerland, a legal notice is mandatory for business websites (UCA art. 3) — missing it risks warnings and looks untrustworthy.',
    },
    datenschutz: {
      label: 'Privacy policy',
      ok: 'A privacy policy is linked.',
      warn: 'The privacy policy is hard to find.',
      fail: 'No privacy policy link was found.',
      recommendation:
        'The revised Swiss Data Protection Act (FADP) requires a privacy policy as soon as you process personal data — practically every website does.',
    },
  },
  errors: {
    invalid_url: 'That does not look like a valid website address. Example: www.yourcompany.ch',
    blocked_url: 'We cannot check this address for security reasons.',
    dns_error: 'We could not find this domain. Is the spelling correct?',
    unreachable: 'The website did not respond. Is it currently offline?',
    timeout: 'The website took too long to respond. Please try again in a moment.',
    not_html: 'There is no web page at this address (no HTML).',
    rate_limited: 'Too many checks in a short time. Please wait a few minutes.',
    turnstile_failed: 'The spam protection could not be verified. Please reload the page.',
    server_error: 'Something went wrong. Please try again later.',
    psi_unavailable: 'The Google performance test is currently unavailable.',
    not_analyzed: 'Please start the website check first.',
    invalid_email: 'Please enter a valid email address.',
    invalid_action: 'Invalid request.',
    method: 'Invalid request.',
  },
  bands: {
    good: {
      title: 'Solid foundation',
      text: 'Your website is in good shape. The remaining points unlock the last bit of potential.',
    },
    mid: {
      title: 'Good, with clear potential',
      text: 'The foundation stands, but you are giving away visibility and trust. The findings below show where.',
    },
    low: {
      title: 'Clear need for action',
      text: 'Your website is currently holding you back — on Google, in security, or on phones. The good news: everything below is fixable.',
    },
  },
  ui: {
    urlLabel: 'Your website address',
    urlPlaceholder: 'www.yourcompany.ch',
    submit: 'Check website',
    running: 'Checking your website …',
    progressOf: 'Checking',
    scoreOf: 'of 100 points',
    resultFor: 'Result for',
    psiTitle: 'Google performance (mobile)',
    psiLoading: 'Google is measuring your loading speed … this takes up to 40 seconds.',
    psiScoreLabel: 'Performance score',
    psiLcp: 'Largest element visible (LCP)',
    psiCls: 'Layout stability (CLS)',
    psiInp: 'Responsiveness (INP)',
    reportTitle: 'Get the detailed report by email',
    reportText:
      'We will send you the analysis with all recommendations — and follow up personally if you have questions.',
    emailLabel: 'Email',
    nameLabel: 'Name / company (optional)',
    reportSubmit: 'Request report',
    reportSuccess: 'Thank you! The report is on its way to your inbox.',
    reportConsent: 'By submitting you agree to the processing as per our privacy policy.',
    ctaTitle: 'Want to discuss the findings?',
    ctaButton: 'Book a free intro call',
    retry: 'Try again',
    checkAnother: 'Check another website',
    disclaimer:
      'Automated analysis of the home page. No substitute for a full audit or legal advice.',
  },
};
```

- [ ] **Step 5: `src/i18n/ui.ts` ergänzen**

Im `de:`-Block nach `'nav.kontakt': 'Kontakt',` einfügen:

```ts
    'nav.websiteCheck': 'Website-Check',
```

Im `en:`-Block nach `'nav.kontakt': 'Contact',` einfügen:

```ts
    'nav.websiteCheck': 'Website check',
```

- [ ] **Step 6: Tests laufen lassen — grün**

Run: `npx vitest run tests/website-check-data.test.ts tests/i18n-ui.test.ts`
Expected: alle PASS (der bestehende i18n-Paritätstest deckt die neuen `ui.ts`-Keys mit ab).

- [ ] **Step 7: Commit**

```bash
git add src/data/websiteCheck.ts src/data/en/websiteCheck.ts src/i18n/ui.ts tests/website-check-data.test.ts
git commit -m "feat(check): DE/EN-Dictionaries fuer Checks, Fehler und Widget-UI

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 9: Widget-Komponente + Seiten DE/EN (TDD mit AstroContainer)

**Files:**
- Create: `src/components/sections/WebsiteCheckWidget.astro`
- Create: `src/pages/website-check.astro`
- Create: `src/pages/en/website-check.astro`
- Create: `tests/website-check-page.test.ts`

**Interfaces:**
- Consumes: `websiteCheckDe`/`websiteCheckEn`, `CHECK_IDS`, `CHECK_CATEGORY`, `CATEGORY_ORDER`, `fillTemplate` (Task 8); HTTP-Kontrakt des Handlers (Tasks 5–7); `Turnstile.astro`, `Button.astro`, `Section.astro`, `PageHero.astro`, `CtaBlock.astro`, `BaseLayout.astro` (bestehend).
- Produces: `<WebsiteCheckWidget lang={…} />`; Seiten `/website-check/` und `/en/website-check/`. DOM-IDs für E2E (Task 10): `wc-form`, `wc-url`, `wc-progress`, `wc-error`, `wc-error-text`, `wc-retry`, `wc-result`, `wc-score-num`, `wc-band-title`, `wc-cats`, `wc-psi`, `wc-psi-body`, `wc-report-form`, `wc-report-success`, `wc-again`.

- [ ] **Step 1: Fehlschlagenden Seiten-Test schreiben**

Create `tests/website-check-page.test.ts`:

```ts
import { expect, test } from 'vitest';
import { experimental_AstroContainer as AstroContainer } from 'astro/container';
import WebsiteCheckDe from '../src/pages/website-check.astro';
import WebsiteCheckEn from '../src/pages/en/website-check.astro';
import Widget from '../src/components/sections/WebsiteCheckWidget.astro';

test('DE-Seite rendert Hero, Widget-Formular und Disclaimer', async () => {
  const c = await AstroContainer.create();
  const html = await c.renderToString(WebsiteCheckDe);
  expect(html).toContain('id="wc-form"');
  expect(html).toContain('Website prüfen');
  expect(html).toContain('action="/check-handler.php"');
  expect(html).toContain('Was wir prüfen');
  expect(html).toContain('keine Rechtsberatung');
});

test('EN-Seite rendert englisches Widget', async () => {
  const c = await AstroContainer.create();
  const html = await c.renderToString(WebsiteCheckEn);
  expect(html).toContain('id="wc-form"');
  expect(html).toContain('Check website');
  expect(html).toContain('What we check');
});

test('Widget bettet Dictionary-JSON und Honeypot ein', async () => {
  const c = await AstroContainer.create();
  const html = await c.renderToString(Widget, { props: { lang: 'de' } });
  expect(html).toContain('id="wc-data"');
  expect(html).toContain('"https_redirect"');
  expect(html).toContain('name="company_url"');
  expect(html).toContain('id="wc-report-form"');
});
```

- [ ] **Step 2: Laufen lassen — muss fehlschlagen**

Run: `npx vitest run tests/website-check-page.test.ts`
Expected: FAIL (Komponenten existieren nicht).

- [ ] **Step 3: Widget anlegen**

Create `src/components/sections/WebsiteCheckWidget.astro`:

```astro
---
/**
 * Website-Check-Widget: URL-Formular → Fortschritt → Ergebnis (Score-Ring,
 * Kategorie-Karten, Google-PSI-Karte) → Report-Formular (Lead).
 * Spricht mit /check-handler.php (JSON). Alle Texte kommen aus dem Dict —
 * hier steht KEIN sichtbarer Text hartkodiert.
 */
import Button from '../ui/Button.astro';
import Turnstile from '../ui/Turnstile.astro';
import { localizedPath, type Lang } from '../../i18n/utils';
import {
  CATEGORY_ORDER,
  CHECK_CATEGORY,
  CHECK_IDS,
  websiteCheckDe,
} from '../../data/websiteCheck';
import { websiteCheckEn } from '../../data/en/websiteCheck';

interface Props {
  lang: Lang;
}
const { lang } = Astro.props;
const dict = lang === 'en' ? websiteCheckEn : websiteCheckDe;
const ctaHref = localizedPath(lang, '/erstgespraech/');
const datenschutzHref = '/datenschutzerklaerung/';

const payload = {
  lang,
  dict,
  checkIds: CHECK_IDS,
  checkCategory: CHECK_CATEGORY,
  categoryOrder: CATEGORY_ORDER,
  ctaHref,
};
---

<div id="wc-root" class="mx-auto max-w-3xl">
  <script type="application/json" id="wc-data" set:html={JSON.stringify(payload)} />

  <!-- Eingabe -->
  <form id="wc-form" method="POST" action="/check-handler.php" class="flex flex-col gap-4" novalidate>
    <label for="wc-url" class="font-mono text-xs uppercase tracking-wider text-white/70">
      {dict.ui.urlLabel}
    </label>
    <div class="flex flex-col gap-3 sm:flex-row">
      <input
        id="wc-url"
        name="url"
        type="text"
        inputmode="url"
        autocomplete="url"
        required
        placeholder={dict.ui.urlPlaceholder}
        class="w-full rounded-md border border-white/15 bg-navy-800 px-4 py-3 text-sm text-white placeholder-white/40 transition focus:border-gold focus:outline-none"
      />
      <Button variant="primary" type="submit" label={dict.ui.submit} class="shrink-0" />
    </div>
    <Turnstile theme="dark" lang={lang} />
  </form>

  <!-- Fortschritt -->
  <div id="wc-progress" hidden class="mt-8 rounded-xl border border-white/10 bg-navy-800/60 p-6" aria-live="polite">
    <p class="font-display text-lg font-bold text-white">{dict.ui.running}</p>
    <p id="wc-progress-label" class="mt-2 font-mono text-sm text-gold-bright"></p>
    <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-white/10">
      <div id="wc-progress-bar" class="h-full w-0 rounded-full bg-gold transition-all duration-500"></div>
    </div>
  </div>

  <!-- Fehler -->
  <div id="wc-error" hidden role="alert" class="mt-8 rounded-xl border border-red-400/30 bg-red-400/10 p-6">
    <p id="wc-error-text" class="text-sm leading-relaxed text-red-200"></p>
    <button id="wc-retry" type="button" class="mt-4 font-mono text-sm text-gold-bright underline hover:text-gold">
      {dict.ui.retry}
    </button>
  </div>

  <!-- Ergebnis -->
  <section id="wc-result" hidden class="mt-10" aria-live="polite">
    <div class="flex flex-col items-center gap-6 rounded-2xl border border-white/10 bg-navy-800/60 p-8 sm:flex-row sm:gap-10">
      <div class="relative h-36 w-36 shrink-0" aria-hidden="true">
        <svg viewBox="0 0 120 120" class="h-full w-full -rotate-90">
          <circle cx="60" cy="60" r="54" fill="none" stroke-width="8" class="stroke-white/10" />
          <circle
            id="wc-ring"
            cx="60" cy="60" r="54" fill="none" stroke-width="8" stroke-linecap="round"
            class="stroke-current transition-[stroke-dashoffset] duration-1000 ease-out motion-reduce:transition-none"
            stroke-dasharray="339.292" stroke-dashoffset="339.292"
          />
        </svg>
        <div class="absolute inset-0 flex flex-col items-center justify-center">
          <span id="wc-score-num" class="font-display text-4xl font-extrabold text-white">0</span>
          <span class="font-mono text-[10px] uppercase tracking-wider text-white/50">{dict.ui.scoreOf}</span>
        </div>
      </div>
      <div>
        <p class="font-mono text-xs text-white/50"><span>{dict.ui.resultFor}</span> <span id="wc-final-url" class="break-all text-white/80"></span></p>
        <h3 id="wc-band-title" class="mt-2 font-display text-2xl font-bold text-white"></h3>
        <p id="wc-band-text" class="mt-2 text-sm leading-relaxed text-white/70"></p>
      </div>
    </div>

    <div id="wc-cats" class="mt-6 grid gap-5"></div>

    <!-- Google PSI -->
    <div id="wc-psi" hidden class="mt-6 rounded-xl border border-white/10 bg-navy-800/60 p-6">
      <h3 class="font-display text-base font-bold text-white">{dict.ui.psiTitle}</h3>
      <div id="wc-psi-body" class="mt-3 text-sm text-white/70">
        <p class="animate-pulse font-mono text-sm text-white/50">{dict.ui.psiLoading}</p>
      </div>
    </div>

    <!-- Report / Lead + CTA -->
    <div class="mt-8 grid gap-5 lg:grid-cols-2">
      <div class="rounded-xl border border-gold/30 bg-gold/10 p-6">
        <h3 class="font-display text-base font-bold text-white">{dict.ui.reportTitle}</h3>
        <p class="mt-2 text-sm leading-relaxed text-white/70">{dict.ui.reportText}</p>
        <form id="wc-report-form" class="mt-4 flex flex-col gap-3" novalidate>
          <label for="wc-email" class="sr-only">{dict.ui.emailLabel}</label>
          <input
            id="wc-email" name="email" type="email" required placeholder={dict.ui.emailLabel}
            class="w-full rounded-md border border-white/15 bg-navy-800 px-4 py-3 text-sm text-white placeholder-white/40 transition focus:border-gold focus:outline-none"
          />
          <label for="wc-name" class="sr-only">{dict.ui.nameLabel}</label>
          <input
            id="wc-name" name="name" type="text" placeholder={dict.ui.nameLabel}
            class="w-full rounded-md border border-white/15 bg-navy-800 px-4 py-3 text-sm text-white placeholder-white/40 transition focus:border-gold focus:outline-none"
          />
          <input type="text" name="company_url" value="" class="hidden" aria-hidden="true" tabindex="-1" autocomplete="off" style="display:none" />
          <Button variant="primary" type="submit" label={dict.ui.reportSubmit} />
          <p class="text-xs leading-relaxed text-white/50">
            {dict.ui.reportConsent}
            <a href={datenschutzHref} class="underline hover:text-white">Datenschutz</a>
          </p>
        </form>
        <p id="wc-report-success" hidden class="mt-4 rounded-md border border-gold/40 bg-navy-900/60 px-4 py-3 text-sm text-gold-bright"></p>
        <p id="wc-report-error" hidden role="alert" class="mt-3 text-sm text-red-300"></p>
      </div>
      <div class="flex flex-col items-start justify-center rounded-xl border border-white/10 bg-navy-800/60 p-6">
        <h3 class="font-display text-base font-bold text-white">{dict.ui.ctaTitle}</h3>
        <Button href={ctaHref} variant="outline" label={dict.ui.ctaButton} class="mt-4" />
        <button id="wc-again" type="button" class="mt-4 font-mono text-sm text-white/60 underline hover:text-gold-bright">
          {dict.ui.checkAnother}
        </button>
      </div>
    </div>

    <p class="mt-6 text-xs leading-relaxed text-white/40">{dict.ui.disclaimer}</p>
  </section>
</div>

<script>
  import { fillTemplate } from '../../data/websiteCheck';

  type Status = 'ok' | 'warn' | 'fail';
  interface CheckResult { id: string; status: Status; value: Record<string, unknown> }
  interface AnalyzePayload {
    ok: boolean; error?: string; score?: number; band?: 'good' | 'mid' | 'low';
    finalUrl?: string; checks?: CheckResult[]; psiAvailable?: boolean;
  }

  const root = document.getElementById('wc-root');
  const dataEl = document.getElementById('wc-data');
  if (root && dataEl) {
    const cfg = JSON.parse(dataEl.textContent || '{}');
    const dict = cfg.dict;
    const endpoint = '/check-handler.php';

    const el = <T extends HTMLElement>(id: string) => document.getElementById(id) as T;
    const form = el<HTMLFormElement>('wc-form');
    const urlInput = el<HTMLInputElement>('wc-url');
    const progress = el<HTMLDivElement>('wc-progress');
    const progressLabel = el<HTMLParagraphElement>('wc-progress-label');
    const progressBar = el<HTMLDivElement>('wc-progress-bar');
    const errorBox = el<HTMLDivElement>('wc-error');
    const errorText = el<HTMLParagraphElement>('wc-error-text');
    const result = el<HTMLElement>('wc-result');
    const ring = el<HTMLElement>('wc-ring');
    const scoreNum = el<HTMLSpanElement>('wc-score-num');
    const psiCard = el<HTMLDivElement>('wc-psi');
    const psiBody = el<HTMLDivElement>('wc-psi-body');
    const reportForm = el<HTMLFormElement>('wc-report-form');

    let currentUrl = '';
    let progressTimer: ReturnType<typeof setInterval> | undefined;

    const BAND_CLASS = { good: 'text-emerald-400', mid: 'text-amber-400', low: 'text-red-400' } as const;
    const STATUS_ICON: Record<Status, [string, string]> = {
      ok: ['✓', 'border-emerald-400/40 bg-emerald-400/10 text-emerald-400'],
      warn: ['!', 'border-amber-400/40 bg-amber-400/10 text-amber-400'],
      fail: ['✕', 'border-red-400/40 bg-red-400/10 text-red-400'],
    };

    function esc(s: string): string {
      const d = document.createElement('span');
      d.textContent = s;
      return d.innerHTML;
    }
    function show(node: HTMLElement, on: boolean) { node.hidden = !on; }
    function errorMessage(code: string): string {
      return dict.errors[code] || dict.errors.server_error;
    }

    // Turnstile-Token abwarten (Widget vorhanden) bzw. leer weiterreichen (dev).
    function getTurnstileToken(): Promise<string> {
      if (!root!.querySelector('.cf-turnstile')) return Promise.resolve('');
      return new Promise((resolve) => {
        const t0 = Date.now();
        const iv = setInterval(() => {
          const inp = root!.querySelector<HTMLInputElement>('input[name="cf-turnstile-response"]');
          if (inp && inp.value) { clearInterval(iv); resolve(inp.value); }
          else if (Date.now() - t0 > 20000) { clearInterval(iv); resolve(''); }
        }, 250);
      });
    }

    function startProgress() {
      const labels = (cfg.checkIds as string[]).map((id) => dict.checks[id]?.label || id);
      let i = 0;
      show(progress, true);
      progressLabel.textContent = `${dict.ui.progressOf} ${labels[0]} …`;
      progressBar.style.width = '4%';
      progressTimer = setInterval(() => {
        i = Math.min(i + 1, labels.length - 1);
        progressLabel.textContent = `${dict.ui.progressOf} ${labels[i]} …`;
        progressBar.style.width = `${Math.round(((i + 1) / labels.length) * 92)}%`;
      }, 350);
    }
    function stopProgress() {
      if (progressTimer) clearInterval(progressTimer);
      progressTimer = undefined;
      show(progress, false);
    }

    function renderResult(p: AnalyzePayload) {
      const score = p.score ?? 0;
      const band = p.band ?? 'low';
      scoreNum.textContent = String(score);
      el<HTMLSpanElement>('wc-final-url').textContent = p.finalUrl ?? currentUrl;
      el<HTMLHeadingElement>('wc-band-title').textContent = dict.bands[band].title;
      el<HTMLParagraphElement>('wc-band-text').textContent = dict.bands[band].text;
      ring.classList.remove(...Object.values(BAND_CLASS));
      ring.classList.add(BAND_CLASS[band]);
      const C = 339.292;
      requestAnimationFrame(() => ring.setAttribute('stroke-dashoffset', String(C * (1 - score / 100))));

      const byCat: Record<string, CheckResult[]> = {};
      for (const c of p.checks ?? []) {
        const cat = cfg.checkCategory[c.id];
        if (!cat || !dict.checks[c.id]) continue; // unbekannte IDs still ignorieren
        (byCat[cat] ??= []).push(c);
      }
      const cats = el<HTMLDivElement>('wc-cats');
      cats.innerHTML = (cfg.categoryOrder as string[])
        .filter((cat) => byCat[cat]?.length)
        .map((cat) => {
          const rows = byCat[cat]
            .map((c) => {
              const copy = dict.checks[c.id];
              const [icon, chip] = STATUS_ICON[c.status] ?? STATUS_ICON.fail;
              const statusText = fillTemplate(copy[c.status] ?? '', c.value ?? {});
              const rec = c.status !== 'ok'
                ? `<p class="mt-1 text-sm leading-relaxed text-white/50">${esc(copy.recommendation)}</p>`
                : '';
              return `
                <li class="flex gap-4 border-t border-white/5 py-4 first:border-t-0 first:pt-0 last:pb-0">
                  <span aria-hidden="true" class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border font-mono text-sm ${chip}">${icon}</span>
                  <div>
                    <p class="font-display text-sm font-bold text-white">${esc(copy.label)}
                      <span class="sr-only">: ${c.status}</span></p>
                    <p class="mt-1 text-sm leading-relaxed text-white/70">${esc(statusText)}</p>
                    ${rec}
                  </div>
                </li>`;
            })
            .join('');
          return `
            <section class="rounded-xl border border-white/10 bg-navy-800/60 p-6">
              <h3 class="font-mono text-xs uppercase tracking-wider text-gold-bright">${esc(dict.categories[cat])}</h3>
              <ul class="mt-4">${rows}</ul>
            </section>`;
        })
        .join('');

      show(result, true);
      if (p.psiAvailable) {
        show(psiCard, true);
        void loadPsi();
      }
      result.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    async function loadPsi() {
      try {
        const ctl = new AbortController();
        const to = setTimeout(() => ctl.abort(), 55000);
        const res = await fetch(endpoint, {
          method: 'POST',
          body: new URLSearchParams({ action: 'psi', url: currentUrl }),
          signal: ctl.signal,
        });
        clearTimeout(to);
        const p = await res.json();
        if (!p.ok || p.performance === null || p.performance === undefined) throw new Error('psi');
        const perfBand = p.performance >= 90 ? 'good' : p.performance >= 50 ? 'mid' : 'low';
        const rows: string[] = [
          `<div><dt class="font-mono text-xs uppercase tracking-wider text-white/40">${esc(dict.ui.psiScoreLabel)}</dt>
           <dd class="mt-1 font-display text-3xl font-extrabold ${BAND_CLASS[perfBand]}">${p.performance}<span class="text-sm text-white/40">/100</span></dd></div>`,
        ];
        if (p.lcpMs != null) rows.push(`<div><dt class="font-mono text-xs uppercase tracking-wider text-white/40">${esc(dict.ui.psiLcp)}</dt><dd class="mt-1 font-display text-xl font-bold text-white">${(p.lcpMs / 1000).toFixed(1)} s</dd></div>`);
        if (p.cls != null) rows.push(`<div><dt class="font-mono text-xs uppercase tracking-wider text-white/40">${esc(dict.ui.psiCls)}</dt><dd class="mt-1 font-display text-xl font-bold text-white">${p.cls}</dd></div>`);
        if (p.inpMs != null) rows.push(`<div><dt class="font-mono text-xs uppercase tracking-wider text-white/40">${esc(dict.ui.psiInp)}</dt><dd class="mt-1 font-display text-xl font-bold text-white">${p.inpMs} ms</dd></div>`);
        psiBody.innerHTML = `<dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">${rows.join('')}</dl>`;
      } catch {
        psiBody.innerHTML = `<p class="text-sm text-white/50">${esc(errorMessage('psi_unavailable'))}</p>`;
      }
    }

    async function startCheck() {
      const raw = urlInput.value.trim();
      if (!raw) { urlInput.focus(); return; }
      currentUrl = raw;
      show(errorBox, false);
      show(result, false);
      form.querySelector('button[type="submit"]')?.setAttribute('disabled', 'true');
      startProgress();
      try {
        const token = await getTurnstileToken();
        const res = await fetch(endpoint, {
          method: 'POST',
          body: new URLSearchParams({ action: 'analyze', url: raw, 'cf-turnstile-response': token }),
        });
        const p: AnalyzePayload = res.status === 429 ? { ok: false, error: 'rate_limited' } : await res.json();
        stopProgress();
        if (!p.ok) {
          errorText.textContent = errorMessage(p.error || 'server_error');
          show(errorBox, true);
        } else {
          currentUrl = p.finalUrl ?? raw;
          renderResult(p);
        }
      } catch {
        stopProgress();
        errorText.textContent = errorMessage('server_error');
        show(errorBox, true);
      } finally {
        form.querySelector('button[type="submit"]')?.removeAttribute('disabled');
        (window as { turnstile?: { reset?: () => void } }).turnstile?.reset?.();
      }
    }

    form.addEventListener('submit', (e) => { e.preventDefault(); void startCheck(); });
    el<HTMLButtonElement>('wc-retry').addEventListener('click', () => { show(errorBox, false); void startCheck(); });
    el<HTMLButtonElement>('wc-again').addEventListener('click', () => {
      show(result, false);
      urlInput.value = '';
      urlInput.focus();
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    reportForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const email = el<HTMLInputElement>('wc-email').value.trim();
      const name = el<HTMLInputElement>('wc-name').value.trim();
      const honeypot = reportForm.querySelector<HTMLInputElement>('input[name="company_url"]')?.value ?? '';
      const reportError = el<HTMLParagraphElement>('wc-report-error');
      show(reportError, false);
      try {
        const res = await fetch(endpoint, {
          method: 'POST',
          body: new URLSearchParams({
            action: 'report', url: currentUrl, email, name, lang: cfg.lang, company_url: honeypot,
          }),
        });
        const p = res.status === 429 ? { ok: false, error: 'rate_limited' } : await res.json();
        if (!p.ok) throw new Error(p.error || 'server_error');
        show(reportForm, false);
        const ok = el<HTMLParagraphElement>('wc-report-success');
        ok.textContent = dict.ui.reportSuccess;
        show(ok, true);
      } catch (err) {
        reportError.textContent = errorMessage(err instanceof Error ? err.message : 'server_error');
        show(reportError, true);
      }
    });

    // Autostart via ?url=… (Startseiten-Teaser)
    const preset = new URLSearchParams(location.search).get('url');
    if (preset) {
      urlInput.value = preset;
      void startCheck();
    }
  }
</script>
```

- [ ] **Step 4: DE-Seite anlegen**

Create `src/pages/website-check.astro`:

```astro
---
import BaseLayout from '../layouts/BaseLayout.astro';
import PageHero from '../components/sections/PageHero.astro';
import Section from '../components/ui/Section.astro';
import CtaBlock from '../components/sections/CtaBlock.astro';
import WebsiteCheckWidget from '../components/sections/WebsiteCheckWidget.astro';
import { CATEGORY_ORDER, CHECK_CATEGORY, CHECK_IDS, websiteCheckDe } from '../data/websiteCheck';

const dict = websiteCheckDe;
const checksByCategory = CATEGORY_ORDER.map((cat) => ({
  label: dict.categories[cat],
  items: CHECK_IDS.filter((id) => CHECK_CATEGORY[id] === cat).map((id) => dict.checks[id].label),
}));
---

<BaseLayout
  title="Kostenloser Website-Check | Swissly IT Solutions"
  description="Prüfen Sie Ihre Website in 30 Sekunden: Sicherheit, SEO, Ladezeit, Mobile und Schweizer Rechtspflichten. Kostenlos, ohne Anmeldung — mit konkreten Empfehlungen."
  path="/website-check/"
  lang="de"
>
  <PageHero
    eyebrow="website-check"
    title="Wie gut ist Ihre Website wirklich?"
    intro="Geben Sie Ihre Adresse ein und erhalten Sie in rund 30 Sekunden eine ehrliche Analyse: Sicherheit, Google-Sichtbarkeit, Ladezeit, Mobile und Schweizer Rechtspflichten — mit konkreten Empfehlungen."
  />

  <Section tone="dark">
    <WebsiteCheckWidget lang="de" />
  </Section>

  <Section tone="light">
    <div class="max-w-3xl">
      <h2 class="font-display text-3xl font-bold tracking-tight text-ink md:text-4xl">Was wir prüfen</h2>
      <p class="mt-4 text-lg leading-relaxed text-ink/70">
        19 automatisierte Prüfungen in fünf Bereichen — die gleichen Grundlagen, die wir bei jedem Kundenprojekt sauber aufsetzen.
      </p>
    </div>
    <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
      {
        checksByCategory.map((cat) => (
          <div class="rounded-xl border border-ink/10 bg-white p-6">
            <h3 class="font-mono text-xs uppercase tracking-wider text-gold-ink">{cat.label}</h3>
            <ul class="mt-3 flex flex-col gap-1.5 text-sm text-ink/70">
              {cat.items.map((item) => (
                <li>{item}</li>
              ))}
            </ul>
          </div>
        ))
      }
    </div>
    <p class="mt-8 max-w-3xl text-sm leading-relaxed text-ink/50">{dict.ui.disclaimer}</p>
  </Section>

  <CtaBlock lang="de" />
</BaseLayout>
```

- [ ] **Step 5: EN-Seite anlegen**

Create `src/pages/en/website-check.astro`:

```astro
---
import BaseLayout from '../../layouts/BaseLayout.astro';
import PageHero from '../../components/sections/PageHero.astro';
import Section from '../../components/ui/Section.astro';
import CtaBlock from '../../components/sections/CtaBlock.astro';
import WebsiteCheckWidget from '../../components/sections/WebsiteCheckWidget.astro';
import { CATEGORY_ORDER, CHECK_CATEGORY, CHECK_IDS } from '../../data/websiteCheck';
import { websiteCheckEn } from '../../data/en/websiteCheck';

const dict = websiteCheckEn;
const checksByCategory = CATEGORY_ORDER.map((cat) => ({
  label: dict.categories[cat],
  items: CHECK_IDS.filter((id) => CHECK_CATEGORY[id] === cat).map((id) => dict.checks[id].label),
}));
---

<BaseLayout
  title="Free website check | Swissly IT Solutions"
  description="Check your website in 30 seconds: security, SEO, loading speed, mobile and Swiss legal requirements. Free, no sign-up — with concrete recommendations."
  path="/en/website-check/"
  lang="en"
>
  <PageHero
    eyebrow="website check"
    title="How good is your website, really?"
    intro="Enter your address and get an honest analysis in about 30 seconds: security, Google visibility, loading speed, mobile and Swiss legal requirements — with concrete recommendations."
  />

  <Section tone="dark">
    <WebsiteCheckWidget lang="en" />
  </Section>

  <Section tone="light">
    <div class="max-w-3xl">
      <h2 class="font-display text-3xl font-bold tracking-tight text-ink md:text-4xl">What we check</h2>
      <p class="mt-4 text-lg leading-relaxed text-ink/70">
        19 automated checks across five areas — the same foundations we set up properly in every client project.
      </p>
    </div>
    <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
      {
        checksByCategory.map((cat) => (
          <div class="rounded-xl border border-ink/10 bg-white p-6">
            <h3 class="font-mono text-xs uppercase tracking-wider text-gold-ink">{cat.label}</h3>
            <ul class="mt-3 flex flex-col gap-1.5 text-sm text-ink/70">
              {cat.items.map((item) => (
                <li>{item}</li>
              ))}
            </ul>
          </div>
        ))
      }
    </div>
    <p class="mt-8 max-w-3xl text-sm leading-relaxed text-ink/50">{dict.ui.disclaimer}</p>
  </Section>

  <CtaBlock lang="en" />
</BaseLayout>
```

- [ ] **Step 6: Tests + Build laufen lassen**

Run: `npx vitest run tests/website-check-page.test.ts`
Expected: 3 PASS.

Run: `npm run build`
Expected: Build ohne Fehler; `dist/website-check/index.html` und `dist/en/website-check/index.html` existieren (`ls dist/website-check dist/en/website-check`).

Sichtprüfung im Dev-Server (`npm run dev` läuft evtl. schon): http://localhost:4321/website-check/ öffnen — Formular sichtbar, Absenden zeigt Fehlerbox (Handler existiert im Dev nicht → `server_error`-Text). Das ist hier das erwartete Verhalten; der volle Flow kommt in Task 10 (Mock) und Task 13 (Staging).

- [ ] **Step 7: Commit**

```bash
git add src/components/sections/WebsiteCheckWidget.astro src/pages/website-check.astro src/pages/en/website-check.astro tests/website-check-page.test.ts
git commit -m "feat(check): Check-Widget + Landingpages DE/EN

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 10: Playwright-E2E mit gemocktem Handler

**Files:**
- Create: `tests/e2e/website-check.spec.ts`
- Modify: `playwright.config.ts`

**Interfaces:**
- Consumes: DOM-IDs des Widgets (Task 9), HTTP-Kontrakt (Tasks 5–7). Der PHP-Handler läuft im Astro-Dev NICHT — alle Handler-Antworten werden via `page.route` gemockt.

- [ ] **Step 1: `playwright.config.ts` um webServer erweitern**

Gesamten Inhalt ersetzen durch:

```ts
import { defineConfig } from '@playwright/test';
export default defineConfig({
  testDir: './tests/e2e',
  use: {
    baseURL: 'http://localhost:4321',
  },
  webServer: {
    command: 'npm run dev',
    url: 'http://localhost:4321',
    reuseExistingServer: true,
    timeout: 60_000,
  },
});
```

- [ ] **Step 2: E2E-Spec schreiben**

Create `tests/e2e/website-check.spec.ts`:

```ts
import { expect, test, type Page } from '@playwright/test';

const analyzeOk = {
  ok: true,
  score: 58,
  band: 'low',
  finalUrl: 'https://beispiel.ch/',
  psiAvailable: true,
  generatedAt: '2026-07-10T12:00:00+02:00',
  checks: [
    { id: 'https_redirect', status: 'ok', value: { scheme: 'https' } },
    { id: 'hsts', status: 'fail', value: {} },
    { id: 'x_content_type_options', status: 'fail', value: {} },
    { id: 'clickjacking', status: 'fail', value: {} },
    { id: 'referrer_policy', status: 'fail', value: {} },
    { id: 'title', status: 'ok', value: { len: 42 } },
    { id: 'meta_description', status: 'fail', value: { len: 0 } },
    { id: 'h1', status: 'warn', value: { count: 2 } },
    { id: 'img_alt', status: 'fail', value: { total: 10, missing: 7 } },
    { id: 'og_tags', status: 'warn', value: { missing: ['og:image'] } },
    { id: 'robots_sitemap', status: 'ok', value: { robots: true, sitemap: true } },
    { id: 'viewport', status: 'ok', value: {} },
    { id: 'favicon', status: 'ok', value: {} },
    { id: 'lang_attr', status: 'fail', value: {} },
    { id: 'compression', status: 'ok', value: { encoding: 'gzip' } },
    { id: 'ttfb', status: 'warn', value: { ms: 1200 } },
    { id: 'html_size', status: 'ok', value: { kb: 90 } },
    { id: 'impressum', status: 'ok', value: {} },
    { id: 'datenschutz', status: 'fail', value: {} },
  ],
};

const psiOk = { ok: true, performance: 43, lcpMs: 4200, cls: 0.31, inpMs: null };

function mockHandler(page: Page, opts?: { analyze?: object; status?: number }) {
  return page.route('**/check-handler.php', async (route) => {
    const body = route.request().postData() ?? '';
    const params = new URLSearchParams(body);
    const action = params.get('action');
    if (opts?.status) {
      return route.fulfill({ status: opts.status, contentType: 'application/json', body: JSON.stringify({ ok: false, error: 'rate_limited' }) });
    }
    if (action === 'analyze') {
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(opts?.analyze ?? analyzeOk) });
    }
    if (action === 'psi') {
      await new Promise((r) => setTimeout(r, 300)); // PSI kommt spaeter
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify(psiOk) });
    }
    if (action === 'report') {
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true }) });
    }
    return route.fulfill({ status: 400, contentType: 'application/json', body: JSON.stringify({ ok: false, error: 'invalid_action' }) });
  });
}

test('Erfolgsflow: Score, Kategorien, PSI und Report', async ({ page }) => {
  await mockHandler(page);
  await page.goto('/website-check/');
  await page.fill('#wc-url', 'beispiel.ch');
  await page.click('#wc-form button[type="submit"]');

  await expect(page.locator('#wc-result')).toBeVisible();
  await expect(page.locator('#wc-score-num')).toHaveText('58');
  await expect(page.locator('#wc-band-title')).toHaveText('Deutlicher Handlungsbedarf');
  // 5 Kategorie-Karten, Platzhalter ersetzt:
  await expect(page.locator('#wc-cats > section')).toHaveCount(5);
  await expect(page.locator('#wc-cats')).toContainText('Bei 7 von 10 Bildern fehlt der Alternativtext.');
  // PSI-Karte laedt nach:
  await expect(page.locator('#wc-psi')).toBeVisible();
  await expect(page.locator('#wc-psi-body')).toContainText('43', { timeout: 10_000 });
  await expect(page.locator('#wc-psi-body')).toContainText('4.2 s');
  // Report absenden:
  await page.fill('#wc-email', 'test@beispiel.ch');
  await page.click('#wc-report-form button[type="submit"]');
  await expect(page.locator('#wc-report-success')).toBeVisible();
});

test('Autostart via ?url= startet den Check automatisch', async ({ page }) => {
  await mockHandler(page);
  await page.goto('/website-check/?url=beispiel.ch');
  await expect(page.locator('#wc-result')).toBeVisible();
  await expect(page.locator('#wc-score-num')).toHaveText('58');
});

test('Fehlerfall: invalid_url zeigt Meldung + Retry', async ({ page }) => {
  await mockHandler(page, { analyze: { ok: false, error: 'invalid_url' } });
  await page.goto('/website-check/');
  await page.fill('#wc-url', '::kaputt::');
  await page.click('#wc-form button[type="submit"]');
  await expect(page.locator('#wc-error')).toBeVisible();
  await expect(page.locator('#wc-error-text')).toContainText('gültigen Website-Adresse');
  await expect(page.locator('#wc-retry')).toBeVisible();
});

test('Rate-Limit (HTTP 429) zeigt die passende Meldung', async ({ page }) => {
  await mockHandler(page, { status: 429 });
  await page.goto('/website-check/');
  await page.fill('#wc-url', 'beispiel.ch');
  await page.click('#wc-form button[type="submit"]');
  await expect(page.locator('#wc-error-text')).toContainText('Zu viele Checks');
});

test('EN-Seite rendert englisches Widget und Ergebnis', async ({ page }) => {
  await mockHandler(page);
  await page.goto('/en/website-check/');
  await page.fill('#wc-url', 'example.ch');
  await page.click('#wc-form button[type="submit"]');
  await expect(page.locator('#wc-band-title')).toHaveText('Clear need for action');
});
```

- [ ] **Step 3: Laufen lassen**

Run: `npx playwright test tests/e2e/website-check.spec.ts`
Expected: 5 passed. (Erststart lädt ggf. Browser herunter: `npx playwright install chromium` falls gefordert.)

- [ ] **Step 4: Commit**

```bash
git add tests/e2e/website-check.spec.ts playwright.config.ts
git commit -m "test(check): E2E-Flows mit gemocktem Handler (Erfolg, Fehler, 429, EN, Autostart)

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 11: Startseiten-Teaser + Navigation (Header/Footer)

**Files:**
- Create: `src/components/sections/WebsiteCheckTeaser.astro`
- Modify: `src/pages/index.astro`, `src/pages/en/index.astro`
- Modify: `src/components/layout/Header.astro`, `src/components/layout/Footer.astro`
- Modify: `tests/header.test.ts`, `tests/footer.test.ts`, `tests/home.test.ts`

**Interfaces:**
- Consumes: `t(lang, 'nav.websiteCheck')` (Task 8), `localizedPath`, Widget-Autostart via `?url=` (Task 9).
- Produces: Sektion `WebsiteCheckTeaser` (GET-Formular → `/website-check/?url=…`, KEIN JS nötig), Nav-Links in Header + Footer.

- [ ] **Step 1: vitest-Erwartungen zuerst ergänzen (fehlschlagend)**

In `tests/header.test.ts`, im ersten Test die Label-Schleife erweitern:

```ts
  for (const label of ['Leistungen', 'Website-Check', 'Über uns', 'FAQ', 'Kontakt']) {
    expect(html).toContain(label);
  }
  expect(html).toContain('href="/website-check/"');
```

In `tests/footer.test.ts`, im ersten Test nach `expect(html).toContain('href="/agb/"');` ergänzen:

```ts
  expect(html).toContain('href="/website-check/"');
  expect(html).toContain('Website-Check');
```

In `tests/home.test.ts` am Dateiende anfügen:

```ts
test('home teasert den Website-Check', async () => {
  const c = await AstroContainer.create();
  const html = decode(await c.renderToString(Index));
  expect(html).toContain('id="wc-teaser"');
  expect(html).toContain('action="/website-check/"');
});
```

Run: `npx vitest run tests/header.test.ts tests/footer.test.ts tests/home.test.ts`
Expected: FAIL (3 Tests rot).

- [ ] **Step 2: Teaser-Komponente anlegen**

Create `src/components/sections/WebsiteCheckTeaser.astro`:

```astro
---
/**
 * Startseiten-Teaser fuer den Website-Check: schmale Sektion mit URL-Feld.
 * Bewusst OHNE JavaScript: GET-Formular auf die Check-Seite, das Widget dort
 * startet ueber den ?url=-Parameter automatisch.
 */
import Button from '../ui/Button.astro';
import Eyebrow from '../ui/Eyebrow.astro';
import { getLang, localizedPath, type Lang } from '../../i18n/utils';

interface Props {
  lang?: Lang;
}
const { lang = getLang(Astro) } = Astro.props;
const checkHref = localizedPath(lang, '/website-check/');

const copy = {
  de: {
    eyebrow: 'website-check',
    heading: 'Wie gut ist Ihre Website?',
    text: 'Kostenloser Sofort-Check: Sicherheit, Google-Sichtbarkeit, Ladezeit, Mobile und Schweizer Rechtspflichten — Ergebnis in rund 30 Sekunden.',
    label: 'Adresse Ihrer Website',
    placeholder: 'www.ihrefirma.ch',
    submit: 'Jetzt prüfen',
  },
  en: {
    eyebrow: 'website check',
    heading: 'How good is your website?',
    text: 'Free instant check: security, Google visibility, loading speed, mobile and Swiss legal requirements — results in about 30 seconds.',
    label: 'Your website address',
    placeholder: 'www.yourcompany.ch',
    submit: 'Check now',
  },
}[lang];
---

<section id="wc-teaser" class="relative overflow-hidden bg-navy-800">
  <div class="pointer-events-none absolute inset-y-0 left-0 w-1/2 bg-gold/5 blur-[120px]" aria-hidden="true"></div>
  <div class="container-x relative py-16 md:py-20">
    <div class="grid gap-8 lg:grid-cols-[1.1fr_0.9fr] lg:items-center lg:gap-16" data-reveal>
      <div>
        <Eyebrow>{copy.eyebrow}</Eyebrow>
        <h2 class="mt-4 font-display text-3xl font-bold tracking-tight text-white md:text-4xl">
          {copy.heading}
        </h2>
        <p class="mt-4 max-w-xl text-lg leading-relaxed text-white/70">{copy.text}</p>
      </div>
      <form method="GET" action={checkHref} class="flex flex-col gap-3 sm:flex-row lg:justify-end">
        <label for="wc-teaser-url" class="sr-only">{copy.label}</label>
        <input
          id="wc-teaser-url"
          name="url"
          type="text"
          inputmode="url"
          required
          placeholder={copy.placeholder}
          class="w-full rounded-md border border-white/15 bg-navy-900 px-4 py-3 text-sm text-white placeholder-white/40 transition focus:border-gold focus:outline-none sm:max-w-xs"
        />
        <Button variant="primary" type="submit" label={copy.submit} class="shrink-0" />
      </form>
    </div>
  </div>
</section>
```

- [ ] **Step 3: Teaser auf beiden Startseiten einbinden**

In `src/pages/index.astro` den Import-Block ergänzen (nach der `WasWirTun`-Zeile):

```ts
import WebsiteCheckTeaser from '../components/sections/WebsiteCheckTeaser.astro';
```

und im Template `<WebsiteCheckTeaser />` direkt nach `<WasWirTun />` einfügen:

```astro
  <Hero />
  <WasWirTun />
  <WebsiteCheckTeaser />
  <WieWirArbeiten />
```

In `src/pages/en/index.astro` analog (Import mit `../../components/…`-Pfad):

```ts
import WebsiteCheckTeaser from '../../components/sections/WebsiteCheckTeaser.astro';
```

```astro
  <Hero />
  <WasWirTun />
  <WebsiteCheckTeaser />
  <WieWirArbeiten />
```

- [ ] **Step 4: Header + Footer verlinken**

In `src/components/layout/Header.astro` das `nav`-Array ergänzen (neuer Eintrag an Position 2):

```ts
const nav = [
  { label: t(lang, 'nav.leistungen'), href: localizedPath(lang, '/leistungen/') },
  { label: t(lang, 'nav.websiteCheck'), href: localizedPath(lang, '/website-check/') },
  { label: t(lang, 'nav.ueberUns'), href: localizedPath(lang, '/ueber-uns/') },
  { label: t(lang, 'nav.faq'), href: localizedPath(lang, '/faq/') },
  { label: t(lang, 'nav.kontakt'), href: localizedPath(lang, '/kontakt/') },
];
```

In `src/components/layout/Footer.astro` die `navLinks` ergänzen — EN-Zweig nach `'All services'`:

```ts
        { label: 'Website check', href: '/en/website-check/' },
```

DE-Zweig nach `'Alle Leistungen'`:

```ts
        { label: 'Website-Check', href: '/website-check/' },
```

- [ ] **Step 5: Tests laufen lassen — grün**

Run: `npx vitest run tests/header.test.ts tests/footer.test.ts tests/home.test.ts tests/home-en.test.ts`
Expected: alle PASS. (Falls `home-en.test.ts` durch den Teaser bricht — unwahrscheinlich, er prüft nur Vorhandensein —, analog zu `home.test.ts` anpassen.)

Run: `npm run build`
Expected: Build ok. Mobile-Nav-Sichtprüfung im Dev-Server: Menü öffnen — der neue Eintrag erscheint automatisch (MobileMenu bekommt dasselbe `nav`-Array).

- [ ] **Step 6: Commit**

```bash
git add src/components/sections/WebsiteCheckTeaser.astro src/pages/index.astro src/pages/en/index.astro src/components/layout/Header.astro src/components/layout/Footer.astro tests/header.test.ts tests/footer.test.ts tests/home.test.ts
git commit -m "feat(check): Startseiten-Teaser + Navigation in Header und Footer

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 12: Datenschutzerklärung ergänzen

**Files:**
- Modify: `src/data/legal.ts`
- Modify: `tests/legal.test.ts`

**Interfaces:**
- Consumes: `datenschutzData: LegalPage` (bestehende Struktur `{heading, body}`).
- Produces: neuer Abschnitt «4. Website-Check»; Folge-Abschnitte um eins hochnummeriert.

- [ ] **Step 1: Fehlschlagenden Test ergänzen**

In `tests/legal.test.ts`, im Test `'Datenschutz contains GA4, DPF, Notion, OpenStreetMap'` ergänzen:

```ts
  expect(html).toContain('Website-Check');
  expect(html).toContain('PageSpeed');
```

Run: `npx vitest run tests/legal.test.ts`
Expected: FAIL.

- [ ] **Step 2: Abschnitt einfügen + renummerieren**

In `src/data/legal.ts` in `datenschutzData.sections` NACH dem Abschnitt `'3. Kontaktformular'` einfügen:

```ts
    {
      heading: '4. Website-Check',
      body: 'Auf unserer Website können Sie freiwillig die Adresse einer Website eingeben und erhalten eine automatisierte technische Analyse. Dabei verarbeiten wir: die eingegebene Website-Adresse samt Analyseergebnis, Ihre IP-Adresse ausschliesslich flüchtig zur Missbrauchsabwehr (Rate-Limiting, keine dauerhafte Speicherung) sowie — nur wenn Sie den E-Mail-Report anfordern — Ihre E-Mail-Adresse und optional Ihren Namen. Report-Anfragen behandeln wir wie Kontaktanfragen (Speicherung in Notion, Zustellung per E-Mail, siehe Ziffer 9). Analyseergebnisse werden bis zu 24 Stunden zwischengespeichert; anonymisierte Check-Protokolle (Adresse, Ergebnis, Zeitpunkt — ohne IP-Adresse) bewahren wir bis zu 90 Tage auf. Für die Performance-Messung übermitteln wir die eingegebene Website-Adresse an die PageSpeed-Insights-Schnittstelle der Google LLC (USA); Personendaten von Ihnen werden dabei nicht übermittelt (siehe Ziffer 8).',
    },
```

Danach die HEADINGS der Folgeabschnitte exakt so umnummerieren (nur die Zahl im String ändern, Inhalte unverändert):

| Alt | Neu |
|---|---|
| `4. Google Analytics (GA4)` | `5. Google Analytics (GA4)` |
| `5. Einwilligung und Cookie-Verwaltung` | `6. Einwilligung und Cookie-Verwaltung` |
| `6. Cookies` | `7. Cookies` |
| `7. Data Privacy Framework und Standarddatenschutzklauseln` | `8. Data Privacy Framework und Standarddatenschutzklauseln` |
| `8. Notion` | `9. Notion` |
| `9. OpenStreetMap` | `10. OpenStreetMap` |
| `10. Hosting` | `11. Hosting` |
| `11. Ihre Rechte` | `12. Ihre Rechte` |
| `12. Beschwerderecht` | `13. Beschwerderecht` |
| `13. Datensicherheit` | `14. Datensicherheit` |
| `14. Aktualität` | `15. Aktualität` |

Falls Body-Texte auf Ziffern verweisen (mit `grep -n "Ziffer" src/data/legal.ts` prüfen): Verweise auf die alte Nummerierung entsprechend anpassen.

- [ ] **Step 3: Tests laufen lassen — grün**

Run: `npx vitest run tests/legal.test.ts`
Expected: PASS.

- [ ] **Step 4: Commit**

```bash
git add src/data/legal.ts tests/legal.test.ts
git commit -m "docs(recht): Datenschutzerklaerung um Website-Check ergaenzt

Co-Authored-By: Claude Fable 5 <noreply@anthropic.com>"
```

---

### Task 13: Gesamtverifikation, Staging, Produktion

**Files:** keine neuen — Verifikation + Deploy-Handoff. WICHTIG: Deploys führt der USER mit `!`-Befehlen aus (Claude ist auf den Live-Hosts blockiert). Artefakte vorbereiten, Befehle übergeben, danach read-only über HTTP verifizieren.

- [ ] **Step 1: Komplette lokale Verifikation**

```bash
php tests/php/run-tests.php && php tests/php/report-labels.test.php
npm test
npx playwright test
```
Expected: alles grün.

- [ ] **Step 2: Laufzeitdaten säubern (Pflicht vor JEDEM Build!)**

Lokale `php -S`-Tests haben in `public/check-data/` Cache/Logs erzeugt; Astro kopiert `public/` 1:1 nach `dist/` — die dürfen NICHT deployt werden:

```bash
rm -rf public/check-data/cache public/check-data/logs
ls public/check-data
```
Expected: nur `.htaccess`.

- [ ] **Step 3: Staging-Build + Deploy-Handoff (User)**

```bash
PUBLIC_SITE_URL=https://test.swisslyit.ch PUBLIC_STAGING=1 npm run build
tar -czf pkg.tar.gz -C dist --exclude='./.htaccess' .
```

Dann dem User diese `!`-Befehle übergeben (Forward-Slash-Pfade, Git Bash):

```bash
! scp -i /c/Users/Admin/.ssh/swissly_deploy /c/Users/Admin/Code/swissly/swissly-website-neu/pkg.tar.gz pacatuho@pacatuho.myhostpoint.ch:~/
! ssh -i /c/Users/Admin/.ssh/swissly_deploy pacatuho@pacatuho.myhostpoint.ch "cd ~/www/test.swisslyit.ch/ && tar -xzf ~/pkg.tar.gz && rm ~/pkg.tar.gz && echo DEPLOY_OK"
```

- [ ] **Step 4: Staging verifizieren (read-only, Claude darf das)**

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://test.swisslyit.ch/website-check/          # → 200
curl -s -X POST https://test.swisslyit.ch/check-handler.php -d "action=analyze&url=https://ecs-luzern.ch"
```
Expected: Mit gesetztem `TURNSTILE_SECRET` in der Staging-`config.php` → `{"ok":false,"error":"turnstile_failed"}` (gut — Schutz aktiv; der echte Flow läuft im Browser). Ohne Secret → echtes Analyse-JSON.

Browser-Test durch den User auf https://test.swisslyit.ch/website-check/: Check für `ecs-luzern.ch` ausführen (Score + 5 Kategorien erscheinen), Report mit eigener E-Mail anfordern → Notion-Lead «Website-Check» + interne Mail + Report-Mail prüfen. Die Select-Option «Website-Check» legt Notion beim ersten Eintrag automatisch an.

- [ ] **Step 5: PSI-Key einrichten (User, einmalig)**

Anleitung an den User: console.cloud.google.com → Projekt wählen/erstellen → «APIs & Services» → «PageSpeed Insights API» aktivieren → «Anmeldedaten» → API-Schlüssel erstellen → Schlüssel auf die PageSpeed-API einschränken. Dann auf dem Server in BEIDE `config.php` (Staging + Prod-Webroot) eintragen:

```php
define('PSI_API_KEY', '<der-key>');
```

Danach auf Staging im Browser prüfen: Google-Karte erscheint nach dem Check und füllt sich innert ~40 s. (Ohne Key bleibt die Karte einfach weg — kein Blocker für den Launch.)

- [ ] **Step 6: Produktions-Build + Deploy-Handoff (User)**

```bash
rm -rf public/check-data/cache public/check-data/logs
npm run build
tar -czf pkg.tar.gz -C dist --exclude='./.htaccess' .
```

```bash
! scp -i /c/Users/Admin/.ssh/swissly_deploy /c/Users/Admin/Code/swissly/swissly-website-neu/pkg.tar.gz pacatuho@pacatuho.myhostpoint.ch:~/
! ssh -i /c/Users/Admin/.ssh/swissly_deploy pacatuho@pacatuho.myhostpoint.ch "cd ~/www/swisslyit.ch/ && tar -xzf ~/pkg.tar.gz && rm ~/pkg.tar.gz && echo DEPLOY_OK"
```

- [ ] **Step 7: Live-Verifikation**

```bash
curl -s -o /dev/null -w "%{http_code}\n" https://swisslyit.ch/website-check/               # → 200
curl -s -o /dev/null -w "%{http_code}\n" https://swisslyit.ch/en/website-check/            # → 200
curl -s https://swisslyit.ch/ | grep -c "website-check"                                     # → ≥ 2 (Nav + Teaser)
curl -s -o /dev/null -w "%{http_code}\n" https://swisslyit.ch/check-data/logs/              # → 403 (gesperrt!)
curl -s https://swisslyit.ch/sitemap-0.xml | grep -c "website-check"                        # → 2 (DE + EN)
curl -s https://swisslyit.ch/datenschutzerklaerung/ | grep -c "Website-Check"               # → ≥ 1
```

Dazu die Intro-Animation mitprüfen (aus dieser Session bereits committed): Seite in frischem Privatfenster laden → Logo-Animation ~1.5 s. Abschliessend ein Browser-Ende-zu-Ende-Check durch den User auf der Live-Seite inkl. Report-Mail.

- [ ] **Step 8: Abschluss**

```bash
git status   # muss sauber sein (pkg.tar.gz ist untracked — ok, wie bisher)
git log --oneline -12
```

Offene Nacharbeit ausserhalb dieses Plans: GitHub-Push (`git push`) nur auf User-Wunsch (Repo ist PUBLIC).

---

## Plan-Self-Review (ausgefüllt)

1. **Spec-Abdeckung:** Architektur/JSON-Kontrakt (Spec §2) → Tasks 5–7; 19 Checks + Scoring (§3) → Tasks 2–4; PSI (§4) → Task 6; SSRF/Abuse (§5) → Tasks 2, 4, 5; Leads/Log/Mails (§6) → Tasks 5, 7; UX/Seiten/i18n (§7) → Tasks 8, 9, 11; Fehlerfälle (§8) → Tasks 8–10; Datenschutz (§9) → Task 12; Testing/Rollout (§10) → alle Test-Steps + Task 13. Keine Lücken gefunden.
2. **Platzhalter-Scan:** keine TBD/TODO; jeder Code-Step enthält vollständigen Code; Erwartungswerte bei jedem Run-Step.
3. **Typ-/Namens-Konsistenz:** `swy_check_*`-Signaturen in Tasks 2–4 = Nutzung in Tasks 5–7; `value`-Felder (Task 3) = Platzhalter in Dictionaries (Task 8) = E2E-Fixture (Task 10); DOM-IDs Task 9 = Selektoren Task 10; `websiteCheckDe/En`, `CHECK_IDS`, `CHECK_CATEGORY`, `CATEGORY_ORDER`, `fillTemplate` überall gleich benannt. `httpProbeScheme`-Semantik («none» = Port 80 zu → ok) in Task 3 und 4 identisch dokumentiert.
