import { test, expect } from '@playwright/test';

// Regression: on a first visit the intro preloader (z-index 9999) fades out over
// the cookie banner. While fading it is already see-through, so the banner is
// visible — but the preloader used to keep swallowing taps until it was removed
// from the DOM, making "Akzeptieren" feel dead on phones.
test('cookie banner can be dismissed while the intro preloader fades out', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/', { waitUntil: 'commit' });

  const banner = page.locator('#cookie-banner');
  await expect(banner).toBeVisible();
  // Fade-out has started: preloader is transparent-ish but still in the DOM.
  await page.waitForFunction(() =>
    document.getElementById('swy-preloader')?.classList.contains('swy-done')
  );

  // Raw coordinate tap (no Playwright actionability retry) — like a real finger.
  const box = await page.locator('[data-consent-accept]').boundingBox();
  if (!box) throw new Error('accept button has no bounding box');
  await page.mouse.click(box.x + box.width / 2, box.y + box.height / 2);

  await expect(banner).toBeHidden({ timeout: 250 });
  expect(await page.evaluate(() => localStorage.getItem('swissly-consent'))).toBe('granted');
});
