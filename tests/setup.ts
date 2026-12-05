// Node >= 25 ships its own global `localStorage` / `sessionStorage`. Without
// `--localstorage-file` they evaluate to undefined, and because the keys already
// exist on globalThis, Vitest's jsdom environment does not replace them with
// jsdom's working implementation. Point them at jsdom's storage explicitly.
// No-op in the `node` environment (no jsdom instance present).
const dom = (globalThis as { jsdom?: { window: Window } }).jsdom;

if (dom) {
  for (const key of ['localStorage', 'sessionStorage'] as const) {
    Object.defineProperty(globalThis, key, {
      configurable: true,
      get: () => dom.window[key],
    });
  }
}
