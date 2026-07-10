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
