import process from 'node:process'
import { defineConfig } from '@playwright/test'
import { profiles } from './devices/profiles'
import { resolveBaseUrl, workerCount, type Target } from './helpers/settings'

/**
 * Config factory shared by playwright.config.ts (dev), playwright.preview.config.ts
 * (production build) and playwright.audit.config.ts (the Lighthouse pass).
 *
 * A factory instead of one config with branches, because the only real difference is
 * which origin and which webServer belong to the run - and because reading the target
 * from the environment inside a config would let the visited URL drift from the server
 * Playwright starts.
 *
 * The Lighthouse switch is set here rather than in the npm script, because every shell has its
 * own syntax for assigning an environment variable and only this one is not shell-specific.
 */
export function buildConfig(target: Target, options: { lighthouse?: boolean } = {}) {
  // Every helper reads the same value the entry config was asked for.
  process.env.BSTORE_TARGET = target
  if (options.lighthouse) process.env.BSTORE_LIGHTHOUSE = '1'
  const baseURL = resolveBaseUrl()

  return defineConfig({
    testDir: './tests/browser/journeys',
    globalSetup: './tests/browser/global-setup.ts',
    outputDir: './test-results',

    // Cold-starting the Vite dev server inside the first navigation is the slowest thing
    // that happens here, and a test that gets rate-limited spends a further 61s waiting out
    // the limiter window (helpers/throttle.ts), so the per-test budget is deliberately loose.
    timeout: 180_000,
    expect: { timeout: 15_000 },

    // One worker by default (see workerCount): the backend is a single-threaded dev server.
    // fullyParallel stays on so that opting into BSTORE_WORKERS>1 spreads by test rather than
    // by file, which is what makes a multi-worker run finish in one pass.
    fullyParallel: true,
    workers: workerCount(),
    retries: 0,
    forbidOnly: Boolean(process.env.CI),

    reporter: [['list'], ['html', { outputFolder: './playwright-report', open: 'never' }]],

    // Printed in the HTML/JSON report so a saved result says which build it measured.
    metadata: { target, baseURL },

    use: {
      baseURL,
      // Nothing is recorded on a passing run; a failure keeps a trace you can open.
      trace: 'retain-on-failure',
      screenshot: 'only-on-failure',
      video: 'off',
      actionTimeout: 15_000,
      navigationTimeout: 30_000,
    },

    projects: profiles.map((profile) => ({
      name: `${profile.name}-chromium`,
      use: { ...profile.use, baseURL },
    })),

    // target=custom means "something else is already serving this URL" - a staging
    // deployment - so no local server is started or expected.
    webServer:
      target === 'custom'
        ? undefined
        : target === 'preview'
          ? {
              // Always rebuild: measuring a stale dist/ is how a regression hides. The
              // strictPort in vite.config.ts makes a busy :4173 fail loudly instead of
              // silently moving to another port.
              command: 'npm run build && npm run preview',
              url: baseURL,
              reuseExistingServer: false,
              timeout: 300_000,
              stdout: 'pipe',
              stderr: 'pipe',
            }
          : {
              command: 'npm run dev',
              url: baseURL,
              reuseExistingServer: true,
              timeout: 120_000,
              stdout: 'pipe',
              stderr: 'pipe',
            },
  })
}
