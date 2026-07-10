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
