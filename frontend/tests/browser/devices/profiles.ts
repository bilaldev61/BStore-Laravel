import { devices } from '@playwright/test'

/**
 * The three device profiles the brief asks for.
 *
 * These are emulated profiles, not physical hardware: Playwright sets the viewport,
 * the scale factor, the touch surface and the user agent, and Chromium applies the
 * same layout/CSS media-query rules a real device would. Network and CPU throttling are
 * deliberately NOT configured here: an unthrottled run should look like the machine it runs
 * on, and realistic conditions belong to the Lighthouse pass (helpers/audit.ts), which
 * simulates slow-4G and a 4x slowdown rather than pretending to measure them.
 *
 * Two of the numbers do not match a stock Playwright descriptor, and that is on
 * purpose: `devices['iPhone 14']` carries a Safari user agent with
 * defaultBrowserType "webkit", and we standardise on Chromium. So each profile takes
 * a descriptor whose user agent belongs to the browser we actually drive and then
 * overrides the geometry the brief specified.
 */

/** Tailwind's `sm` breakpoint: below it the storefront swaps to the phone chrome. */
const PHONE_CHROME_BELOW = 640

export type ProfileName = 'desktop' | 'mobile' | 'tablet'

export type DeviceProfile = {
  /** Matches the project name in the config factory: `${name}-chromium`. */
  name: ProfileName
  label: string
  /** True when the viewport is narrow enough to show the bottom bar and drawer. */
  phoneLayout: boolean
  use: {
    viewport: { width: number; height: number }
    screen: { width: number; height: number }
    deviceScaleFactor: number
    isMobile: boolean
    hasTouch: boolean
    userAgent: string
    defaultBrowserType: 'chromium'
  }
}

const DESKTOP_VIEWPORT = { width: 1920, height: 1080 }
const MOBILE_VIEWPORT = { width: 390, height: 844 }
const TABLET_VIEWPORT = { width: 820, height: 1180 }

export const desktop: DeviceProfile = {
  name: 'desktop',
  label: 'Desktop 1920x1080',
  phoneLayout: false,
  use: {
    ...devices['Desktop Chrome'],
    viewport: DESKTOP_VIEWPORT,
    screen: DESKTOP_VIEWPORT,
    deviceScaleFactor: 1,
    isMobile: false,
    hasTouch: false,
    defaultBrowserType: 'chromium',
  },
}

export const mobile: DeviceProfile = {
  name: 'mobile',
  label: 'Mobile 390x844',
  phoneLayout: MOBILE_VIEWPORT.width < PHONE_CHROME_BELOW,
  use: {
    ...devices['Pixel 7'],
    viewport: MOBILE_VIEWPORT,
    screen: MOBILE_VIEWPORT,
    // 3x is the scale factor of the 390x844 class of phone (Pixel 7 ships at 2.625).
    deviceScaleFactor: 3,
    isMobile: true,
    hasTouch: true,
    defaultBrowserType: 'chromium',
  },
}

export const tablet: DeviceProfile = {
  name: 'tablet',
  label: 'Tablet 820x1180',
  // 820 CSS px is wider than the `sm` breakpoint, so a tablet gets the desktop
  // header and category bar while still reporting a touch surface. Journeys branch
  // on this value instead of assuming "not desktop means phone".
  phoneLayout: TABLET_VIEWPORT.width < PHONE_CHROME_BELOW,
  use: {
    ...devices['Desktop Chrome'],
    viewport: TABLET_VIEWPORT,
    screen: TABLET_VIEWPORT,
    deviceScaleFactor: 2,
    // isMobile stays false: with a wide viewport the mobile viewport-meta shrink would
    // fight the layout the CSS actually produces on a tablet.
    isMobile: false,
    hasTouch: true,
    defaultBrowserType: 'chromium',
  },
}

export const profiles: DeviceProfile[] = [desktop, mobile, tablet]

export function profileFor(projectName: string): DeviceProfile {
  const match = profiles.find((profile) => `${profile.name}-chromium` === projectName)
  if (!match) {
    throw new Error(
      `Unknown Playwright project "${projectName}". Expected one of: ` +
        profiles.map((profile) => `${profile.name}-chromium`).join(', '),
    )
  }
  return match
}
