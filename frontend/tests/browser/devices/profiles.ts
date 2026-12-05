import { devices } from '@playwright/test'
import survey from '../../../survey.config.mjs'

/**
 * The device profiles the survey and the journeys run at.
 *
 * These are emulated profiles, not physical hardware: Playwright sets the viewport, the scale factor,
 * the touch surface and the user agent, and Chromium applies the same layout/CSS media-query rules a
 * real device would. Network and CPU throttling are deliberately NOT configured here: an unthrottled
 * run should look like the machine it runs on, and realistic conditions belong to the Lighthouse pass
 * (helpers/audit.ts), which simulates slow-4G and a 4x slowdown rather than pretending to measure them.
 *
 * The list itself lives in `devices` in survey.config.mjs, because which viewports are worth measuring
 * is a fact about the site - a theme whose breakpoints differ from this one's needs different numbers,
 * and nothing about building a profile from them does. Two of the shipped numbers do not match a stock
 * Playwright descriptor on purpose: the descriptors carry a Safari user agent for phones, and this suite
 * standardises on Chromium, so each profile takes a descriptor for its user agent and overrides the
 * geometry the site actually has to be measured at.
 */

/** Below this CSS px the site swaps to its phone chrome. Tailwind's `sm` here. */
const PHONE_CHROME_BELOW = Number(survey.phoneChromeBelow)

export type ProfileName = string

export type DeviceProfile = {
  /** Matches the project name in the config factory: `${name}-chromium`. */
  name: ProfileName
  label: string
  /** True when the viewport is narrow enough to show the bottom bar and drawer. */
  phoneLayout: boolean
  /** Lighthouse's preset for this profile. It has two values; tablet is a judgement, see the config. */
  formFactor: 'mobile' | 'desktop'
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

/** One entry of `devices` in survey.config.mjs becomes one Playwright profile. */
function buildProfile(spec: (typeof survey.devices)[number]): DeviceProfile {
  const descriptor = devices[spec.base as keyof typeof devices] ?? devices['Desktop Chrome']
  return {
    name: spec.name,
    label: spec.label,
    phoneLayout: spec.viewport.width < PHONE_CHROME_BELOW,
    formFactor: spec.formFactor,
    use: {
      ...descriptor,
      viewport: spec.viewport,
      screen: spec.viewport,
      deviceScaleFactor: spec.deviceScaleFactor,
      isMobile: spec.isMobile,
      hasTouch: spec.hasTouch,
      // An emulated profile is still driven by the one browser this suite standardises on.
      defaultBrowserType: 'chromium',
    },
  }
}

export const profiles: DeviceProfile[] = survey.devices.map(buildProfile)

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
