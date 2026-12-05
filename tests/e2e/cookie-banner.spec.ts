import { test, expect } from '@playwright/test';

// Regression: on a first visit the intro preloader (z-index 9999) covers the
// cookie banner. It used to swallow taps on "Akzeptieren" — on iOS Safari for
// several seconds after it had visually disappeared. The preloader is purely
// decorative and must never intercept input, at any point of its lifetime.
test('intro preloader never blocks taps on the cookie banner', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/', { waitUntil: 'commit' });

  const banner = page.locator('#cookie-banner');
  await expect(banner).toBeVisible();
  // Preloader is still in the DOM (opaque or fading) at this point.
  expect(await page.evaluate(() => !!document.getElementById('swy-preloader'))).toBe(true);

  // Raw coordinate tap (no Playwright actionability retry) — like a real finger.
  const box = await page.locator('[data-consent-accept]').boundingBox();
  if (!box) throw new Error('accept button has no bounding box');
  await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);

  await expect(banner).toBeHidden({ timeout: 250 });
  expect(await page.evaluate(() => localStorage.getItem('swissly-consent'))).toBe('granted');
});
