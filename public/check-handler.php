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
