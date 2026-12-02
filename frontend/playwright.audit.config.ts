import { buildConfig } from './tests/browser/config'

/**
 * The Lighthouse pass: `npm run build`, `vite preview`, then one audit per key route.
 *
 * Always against the production build, for the same reason the Core Web Vitals run is: a dev
 * server reports unbundled modules, an unminified React and a cold transform per request, so
 * its numbers describe Vite rather than the storefront.
 *
 * The npm script narrows the run to journeys/05-performance.spec.ts, because the four
 * functional journeys add nothing to an audit and would cost another seven minutes. The
 * Lighthouse test inside that file is the only one this config turns on; the Web Vitals test
 * runs beside it as a same-build cross-check.
 */
export default buildConfig('preview', { lighthouse: true })
