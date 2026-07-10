# Website-Check — Design-Spec

**Datum:** 2026-07-10 · **Status:** freigegeben (Variante C, Hybrid) · **Ziel-Release:** V1 auf test.swisslyit.ch, dann prod

## 1. Ziel & Kontext

Lead-Generierung für swisslyit.ch: Besucher geben die URL ihrer Website ein und erhalten sofort eine
verständliche Analyse mit konkreten Verbesserungsvorschlägen. Der Check positioniert Swissly als
kompetent und führt zum Erstgespräch. Kein Login, kein E-Mail-Zwang.

**Mit dem User bestätigte Entscheidungen:**

1. Ergebnis wird **direkt angezeigt**; optional «Detaillierter Report per E-Mail» → Lead in Notion.
2. **Eigene Seite** `/website-check` (DE) + `/en/website-check` (EN) als Landingpage, dazu
   Teaser-Sektion mit URL-Feld auf der Startseite und Link in der Navigation.
3. **Hybrid-Analyse:** eigene PHP-Checks liefern das Ergebnis in 2–5 s, der Google-PageSpeed-Score
   (Lighthouse, mobil) lädt asynchron nach.

## 2. Architektur

```
Browser (Astro-Seite, vanilla JS)
  │  POST /check-handler.php  action=analyze  {url, turnstileToken}
  │  ← JSON {score, checks:[{id, status, value?}], finalUrl, psiAvailable}   (2–5 s)
  │  POST /check-handler.php  action=psi      {url}
  │  ← JSON {performanceScore, lcp, cls, inp}              (15–40 s, 24 h Cache)
  │  POST /check-handler.php  action=report   {url, email, name?, lang}
  │  ← JSON {ok}   → Notion-Lead + Mail an info@ + Report-Mail an Besucher
  ▼
public/check-handler.php   — HTTP-Schicht: Validierung, Rate-Limit, Turnstile, Routing
public/check-lib.php       — reine Analyse-Funktionen (testbar, kein I/O in der Kernlogik)
public/check-data/         — .htaccess «Require all denied»; cache/ (Analyze 1 h, PSI 24 h),
                             logs/ (JSONL, anonyme Checks), ratelimit/
```

- Muster wie `contact-handler.php`: Secrets in `config.php` (nur auf dem Server), Datei-basiertes
  Rate-Limit, Honeypot beim Report-Formular.
- **PHP liefert nur Check-IDs, Status (`ok|warn|fail`) und Messwerte.** Alle sichtbaren Texte
  (Labels, Details, Empfehlungen) liegen im Frontend unter `src/data/websiteCheck.ts` (DE) und
  `src/data/en/websiteCheck.ts` (EN) — sauberes i18n, PHP bleibt sprachneutral.
- `action=report` vertraut keinem Client-Payload: Das Analyze-Ergebnis wird serverseitig 1 h
  gecacht (Key = Hash der normalisierten URL); der Report liest aus dem Cache, sonst Re-Analyse.
- `action=psi` läuft nur für URLs, die im Analyze-Cache stehen (verhindert Quota-Abuse).

## 3. Checks (V1)

Kategorien: **Sicherheit · SEO & Sichtbarkeit · Technik & Performance · Mobile · Recht (CH)**.
Status: `ok` = volle Punkte, `warn` = halbe, `fail` = 0. Score = gerundetes Verhältnis zur
Maximalpunktzahl (0–100). Bänder: ≥ 85 grün «Solide Basis», 60–84 orange «Gut, mit klaren
Potenzialen», < 60 rot «Deutlicher Handlungsbedarf».

| ID | Kategorie | Gewicht | Logik (Richtwerte) |
|---|---|---|---|
| `https_redirect` | Sicherheit | 10 | http→https-Umleitung landet auf https |
| `hsts` | Sicherheit | 5 | Strict-Transport-Security vorhanden |
| `x_content_type_options` | Sicherheit | 3 | nosniff vorhanden |
| `clickjacking` | Sicherheit | 4 | X-Frame-Options **oder** CSP frame-ancestors |
| `referrer_policy` | Sicherheit | 2 | Referrer-Policy vorhanden |
| `title` | SEO | 8 | vorhanden; 10–60 Zeichen sonst warn |
| `meta_description` | SEO | 8 | vorhanden; 50–160 Zeichen sonst warn |
| `h1` | SEO | 6 | genau eine = ok, mehrere = warn, keine = fail |
| `img_alt` | SEO | 5 | 0 fehlende = ok, ≤ 20 % = warn, > 20 % = fail (nur wenn Bilder da) |
| `og_tags` | SEO | 4 | og:title/description/image: alle = ok, teils = warn, keine = fail |
| `robots_sitemap` | SEO | 4 | robots.txt erreichbar; Sitemap referenziert oder /sitemap.xml da |
| `viewport` | Mobile | 8 | Viewport-Meta vorhanden |
| `favicon` | Technik | 2 | Favicon-Link oder /favicon.ico erreichbar |
| `lang_attr` | Technik | 2 | `<html lang>` gesetzt |
| `compression` | Technik | 5 | gzip/brotli auf HTML-Antwort |
| `ttfb` | Technik | 6 | < 0.8 s ok, < 1.8 s warn, sonst fail |
| `html_size` | Technik | 3 | HTML < 150 KB ok, < 500 KB warn, sonst fail |
| `impressum` | Recht | 5 | Link «Impressum/Imprint/Legal notice» im HTML auffindbar |
| `datenschutz` | Recht | 5 | Link «Datenschutz/Privacy» im HTML auffindbar |

Exakte Schwellwerte sind Implementierungsdetail; die Tabelle gibt Richtwerte vor. Die
Empfehlungstexte sind verkaufsorientiert formuliert (Klartext für Laien, führen Richtung
Erstgespräch), ohne Angstmacherei.

## 4. Google-Modul (PSI)

- Serverseitiger Proxy (`action=psi`) auf die PageSpeed-Insights-API, `strategy=mobile`,
  Kategorie Performance. Extrahiert: Performance-Score, LCP, CLS, INP.
- API-Key kostenlos (Google Cloud Console), liegt als `PSI_API_KEY` in `config.php`.
  **Ohne Key:** `psiAvailable:false` im Analyze-Response → Frontend zeigt die Google-Karte gar
  nicht. Die Seite funktioniert immer.
- Datei-Cache 24 h pro URL. Curl-Timeout serverseitig 45 s; Client bricht nach 50 s ab und blendet
  die Karte mit Kurzhinweis aus.

## 5. Sicherheit (SSRF & Abuse)

- URL-Normalisierung: fehlendes Schema → `https://`; nur http/https; kein Userinfo; nur Port
  80/443; IDN via `idn_to_ascii`.
- DNS auflösen, **alle** A/AAAA-Records gegen private/reservierte Bereiche prüfen (0/8, 10/8,
  100.64/10, 127/8, 169.254/16, 172.16/12, 192.168/16, ::1, fc00::/7, fe80::/10 …).
  Curl via `CURLOPT_RESOLVE` auf die geprüfte IP pinnen (DNS-Rebinding-Schutz).
- Redirects **manuell** folgen (max. 5), jede Hop-URL komplett neu validieren.
- Connect-Timeout 5 s, Total 10 s, Download-Abbruch > 1.5 MB, nur `text/html` wird analysiert.
- Transparenter User-Agent: `SwisslyCheck/1.0 (+https://swisslyit.ch/website-check)`.
- Rate-Limits pro IP: analyze 5/10 min, report 3/10 min, psi an Analyze-Cache gekoppelt.
- Turnstile-Verifikation serverseitig beim `analyze` (bestehende Komponente wiederverwenden).

## 6. Leads, Log & Mails

- **Report (mit E-Mail):** Notion-Leads-DB-Eintrag — Lead = Name oder Domain, E-Mail, Nachricht =
  «Website-Check für ‹URL› — Score n/100, Top-Befunde: …», Quelle = «Website-Check», Status =
  «Neu», Eingangsdatum. Dazu Mail an `CONTACT_MAIL_TO` und eine Report-Mail an den Besucher
  (Zusammenfassung, Top-3-Empfehlungen, CTA Erstgespräch; Sprache gemäss `lang`-Parameter).
- **Anonyme Checks:** kein Notion-Eintrag. JSONL-Log in `check-data/logs/` (Datum, URL, Score,
  Statuscodes — keine IP im Log). Periodisch manuell einsehbar.

## 7. Frontend / UX

- **Seite** `src/pages/website-check.astro` + `src/pages/en/website-check.astro`: PageHero,
  Check-Widget (URL-Feld, Turnstile, Button), Sektion «Was wir prüfen», Disclaimer, CtaBlock.
- **Ablauf:** Submit → Fortschrittsanzeige (Check-Namen ticken durch) → Ergebnis: Score-Ring,
  5 Kategorie-Karten mit Ampel-Befunden (✓/⚠/✗) + Empfehlungssatz, Google-Karte lädt nach.
  Darunter Report-Formular (E-Mail, Name optional, Honeypot) und CTA Erstgespräch.
- **Autostart:** `?url=…` startet den Check automatisch, sobald das Turnstile-Token vorliegt.
- **Startseite:** neue schlanke Sektion `WebsiteCheckTeaser.astro` (DE/EN) mit URL-Feld →
  Weiterleitung auf `/website-check/?url=…`.
- **Navigation:** Link «Website-Check» in Header und Footer (DE/EN, `ui.ts`).
- **A11y/Motion:** Statusfarben mit Icons kombiniert (nicht nur Farbe), `prefers-reduced-motion`
  respektiert, Live-Region für Fortschritt/Ergebnis.
- Ergebnis-Disclaimer: «Automatisierte Analyse, keine Rechtsberatung.»

## 8. Fehlerfälle

Fehlercodes vom Handler, Texte im Frontend (DE/EN), jeweils mit Retry-Möglichkeit:
`invalid_url`, `blocked_url` (private IP etc.), `dns_error`, `unreachable`, `timeout`,
`not_html`, `rate_limited` (HTTP 429), `turnstile_failed`, `server_error`.
PSI-Fehler/Timeout → Karte verschwindet mit Kurzhinweis, Ergebnis bleibt vollständig nutzbar.

## 9. Datenschutz

`src/data/legal.ts` (+ EN-Pendant) um Abschnitt «Website-Check» ergänzen: Zweck, verarbeitete
Daten (eingegebene URL; IP nur flüchtig fürs Rate-Limit; optional E-Mail/Name beim Report),
Übermittlung der URL an Google LLC (USA) für den PageSpeed-Test, Cache 24 h, Log-Aufbewahrung
90 Tage, keine Weitergabe an Dritte.

## 10. Testing & Rollout

1. **Analyzer-Kern:** `check-lib.php` rein funktional (`analyzeHtml($html, $headers, $timing)`),
   CLI-Testskript mit HTML-Fixtures (gute/schlechte Seite) + Live-Smoke gegen echte Sites.
   PHP lokal via winget installieren.
2. **vitest:** jede Check-ID und jeder Fehlercode hat DE- **und** EN-Texte (Vollständigkeits-Test
   gegen eine gemeinsame ID-Liste).
3. **Playwright:** Widget-Flow mit gemocktem Handler-JSON (Erfolg, Fehler, Rate-Limit).
4. **Staging:** Deploy auf test.swisslyit.ch (`PUBLIC_STAGING=1`), manuelle curl-Checkliste im
   Handler-Header (wie beim contact-handler), Turnstile + PSI mit echten Keys.
5. **Prod-Deploy** via bestehendem tar/scp-Workflow (User führt aus), danach Live-Verifikation
   über HTTP. `config.php` auf dem Server um `PSI_API_KEY` ergänzen (Anleitung wird geliefert).

## 11. Nicht in V1 (bewusst)

PDF-Report, Screenshot der geprüften Site, Wettbewerbsvergleich, Check-Historie/Monitoring
(mögliches späteres Angebot), Desktop-PSI-Strategie, mehrsprachige Analyse von Unterseiten.
