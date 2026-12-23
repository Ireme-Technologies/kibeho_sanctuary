import { useEffect } from 'react'

/**
 * Counts views, shares and downloads for the admin Statistics page.
 * Nothing personal is sent: the server keeps no IP address, name or cookie.
 */

const SOURCE_KEY = 'kibeho.source'
const SOURCES = ['whatsapp', 'facebook', 'instagram', 'x', 'telegram', 'email', 'shared']

function fromReferrer() {
  let host = ''
  try {
    host = document.referrer ? new URL(document.referrer).hostname : ''
  } catch {
    return 'direct'
  }
  if (!host || host === window.location.hostname) return 'direct'
  if (/whatsapp/.test(host)) return 'whatsapp'
  if (/(^|\.)(facebook\.com|fb\.com|fb\.me)$/.test(host)) return 'facebook'
  if (/instagram\.com$/.test(host)) return 'instagram'
  if (/(^|\.)(t\.co|twitter\.com|x\.com)$/.test(host)) return 'x'
  if (/(^|\.)(t\.me|telegram\.org)$/.test(host)) return 'telegram'
  if (/mail\./.test(host)) return 'email'
  if (/(google|bing|yahoo|duckduckgo|ecosia|yandex|baidu)\./.test(host)) return 'search'
  return 'link'
}

/** Where this visit came from, decided once when the visitor arrives. */
export function visitSource() {
  if (typeof window === 'undefined') return 'direct'
  try {
    const params = new URLSearchParams(window.location.search)
    const tagged = params.get('s')
    if (tagged) {
      // Keep the address clean, so a link copied from here does not carry the tag on.
      params.delete('s')
      const query = params.toString()
      window.history.replaceState(window.history.state, '', window.location.pathname + (query ? `?${query}` : '') + window.location.hash)
      const source = SOURCES.includes(tagged) ? tagged : 'shared'
      sessionStorage.setItem(SOURCE_KEY, source)
      return source
    }
    const known = sessionStorage.getItem(SOURCE_KEY)
    if (known) return known
    const source = fromReferrer()
    sessionStorage.setItem(SOURCE_KEY, source)
    return source
  } catch {
    return 'direct'
  }
}

function currentLocale() {
  const first = window.location.pathname.split('/')[1] || ''
  return /^[a-z]{2,3}(-[a-z]{2})?$/i.test(first) ? first : document.documentElement.lang || null
}

export function track(type, id, action, extra = {}) {
  if (typeof window === 'undefined' || !type || id === undefined || id === null || id === '') return
  // Staff previewing the site are not counted (the server checks this too).
  if (window.location.pathname.startsWith('/admin')) return
  const body = JSON.stringify({
    type,
    id: String(id),
    action,
    source: visitSource(),
    locale: currentLocale(),
    ...extra,
  })
  try {
    fetch(`${import.meta.env.VITE_API_URL || ''}/api/track`, {
      method: 'POST',
      credentials: 'include',
      keepalive: true,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      body,
    }).catch(() => {})
  } catch {
    /* counting must never break the page */
  }
}

/** Counts one view when the item is on screen. */
export function useTrackView(type, id) {
  useEffect(() => {
    if (id !== undefined && id !== null && id !== '') track(type, id, 'view')
  }, [type, id])
}

/** The link people send: apps show a preview with the picture, people land on the page. */
export function shareLink(type, slug, locale, via) {
  const origin = typeof window !== 'undefined' ? window.location.origin : ''
  const params = new URLSearchParams()
  if (locale) params.set('l', locale)
  if (via) params.set('via', via)
  return `${origin}/s/${type}/${encodeURIComponent(slug)}?${params.toString()}`
}
