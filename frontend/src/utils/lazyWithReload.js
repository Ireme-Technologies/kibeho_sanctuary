import { lazy } from 'react'

const KEY = 'kibeho.reloadedForNewVersion'
const WINDOW_MS = 10000

/**
 * After a deploy, page files get new names and the old ones are removed.
 * A tab opened before the deploy then fails to load the next page.
 * Reload so the browser picks up the new version — at most once every
 * 10 seconds, so a file that is really missing shows the error instead
 * of reloading forever.
 */
export function reloadForNewVersion() {
  const last = Number(sessionStorage.getItem(KEY) || 0)
  if (Date.now() - last < WINDOW_MS) return false
  sessionStorage.setItem(KEY, String(Date.now()))
  window.location.reload()
  return true
}

export default function lazyWithReload(load) {
  return lazy(() =>
    load().catch((err) => {
      if (reloadForNewVersion()) return new Promise(() => {}) // page is reloading
      throw err
    })
  )
}
