import { buildConfig } from './tests/browser/config'

/**
 * Default browser run: the Vite dev server on http://localhost:5173.
 *
 * Use this for journey correctness. Do NOT quote Core Web Vitals from it - a dev
 * server ships un-minified modules and an on-demand transform per file, so LCP and INP
 * are pessimistic by construction. For numbers, run:
 *
 *     npm run test:browser:preview
 */
export default buildConfig('dev')
