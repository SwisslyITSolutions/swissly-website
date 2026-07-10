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

async function mockHandler(page: Page, opts?: { analyze?: object; status?: number }) {
  // Cloudflare-Turnstile im Test kappen: localhost ist keine gueltige Widget-Domain,
  // ohne Abbruch wuerde jeder Test auf das (nie kommende) Token warten.
  await page.route('**/challenges.cloudflare.com/**', (route) => route.abort());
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
