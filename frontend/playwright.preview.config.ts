import { buildConfig } from './tests/browser/config'

/**
 * Production-build run: `npm run build` then `vite preview` on http://localhost:4173.
 *
 * This is the profile whose Web Vitals resemble a visitor's, because it measures the same
 * hashed, minified bundle that ships - the dev server does not. The build always runs first:
 * a stale dist/ is how a regression hides.
 */
export default buildConfig('preview')
