<?php
/**
 * Swissly IT — Website-Check Handler
 * ====================================
 * JSON-API fuer das Check-Widget. Actions:
 *   analyze — prueft eine URL (Rate-Limit 5/10 min/IP, Turnstile wenn Secret gesetzt)
 *   psi     — Google-PageSpeed-Proxy (24h-Cache, nur nach Analyze)
 *   report  — E-Mail-Report + Notion-Lead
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
if (defined('SWY_WC_NO_RUN')) {
    return; // Testmodus: nur Funktionsdefinitionen laden
}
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
        swy_wc_psi($ip, $dataDir, (string) $psiKey);
        // beendet den Request selbst
    case 'report':
        swy_wc_report($ip, $dataDir, (string) $notionToken, (string) $notionDbId, (string) $mailTo);
        // beendet den Request selbst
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
    $labels   = swy_wc_check_labels($lang);
    $labelsDe = swy_wc_check_labels('de');
    $top      = array_map(static fn(array $c): string => $labels[$c['id']] ?? (string) $c['id'], array_slice($fails, 0, 3));
    $topDe    = array_map(static fn(array $c): string => $labelsDe[$c['id']] ?? (string) $c['id'], array_slice($fails, 0, 3));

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
        // @: JSON-Body darf nie durch mail()-Warnungen verschmutzt werden (z.B. dev ohne Mailserver).
        if (@mail($mailTo, $enc('[Swissly] Website-Check-Lead: ' . $host . ' (' . $score . '/100)'), $body, $mailHeaders . "\r\nReply-To: " . $email) === false) {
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
    if (@mail($email, $enc($subject), $body, $mailHeaders) === false) {
        error_log('[check-handler] Report-Mail an Besucher fehlgeschlagen');
    }

    swy_wc_json(['ok' => true]);
}
