/**
 * Lets plain Node run the survey's TypeScript, with no compiler and no extra dependency.
 *
 * Node 22.18+ strips TypeScript types on its own (tests/browser/tsconfig.json sets
 * `erasableSyntaxOnly`, so every file there is strippable). What it will not do is resolve the
 * extensionless imports the suite is written with (`from '../helpers/audit'`): Playwright's loader
 * used to. This hook adds exactly that and nothing else - a relative specifier with no extension that
 * Node cannot find is retried with `.ts`.
 *
 * Used as `node --import ./scripts/ts-hooks.mjs tests/browser/survey/run.ts` (scripts/survey.mjs does
 * this). The same file is loaded twice: once on the main thread, where it registers itself, and once
 * on the loader thread, where only the exported `resolve` hook matters.
 */
import { register } from 'node:module'
import { isMainThread } from 'node:worker_threads'

if (isMainThread) register(import.meta.url)

export async function resolve(specifier, context, nextResolve) {
  try {
    return await nextResolve(specifier, context)
  } catch (error) {
    const relative = specifier.startsWith('./') || specifier.startsWith('../')
    const hasExtension = /\.[cm]?[jt]s$/.test(specifier)
    if (error?.code !== 'ERR_MODULE_NOT_FOUND' || !relative || hasExtension) throw error
    return nextResolve(`${specifier}.ts`, context)
  }
}
