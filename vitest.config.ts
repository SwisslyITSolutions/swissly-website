import { getViteConfig } from 'astro/config';
export default getViteConfig({
  test: { environment: 'node', include: ['tests/**/*.test.ts'], setupFiles: ['tests/setup.ts'] },
});
