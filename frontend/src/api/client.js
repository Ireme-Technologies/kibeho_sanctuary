const API_BASE = import.meta.env.VITE_API_URL || ''
const IS_DEV = import.meta.env.DEV

function apiUnreachableMessage(detail = '') {
  if (IS_DEV) {
    return (
      'Could not reach the API server. Start Laravel with: php artisan serve --host=127.0.0.1 --port=8000' +
      (detail ? ` (${detail})` : '')
    )
  }
  return (
    'Could not reach the API. On the live server, ensure Nginx routes /api and /sanctum to Laravel (index.php), PHP-FPM is running, and APP_URL / SANCTUM_STATEFUL_DOMAINS match this domain.' +
    (detail ? ` (${detail})` : '')
  )
}

function getCookie(name) {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))
  return match ? decodeURIComponent(match[1]) : null
}

export async function ensureCsrf() {
  try {
    const res = await fetch(`${API_BASE}/sanctum/csrf-cookie`, {
      credentials: 'include',
    })
    if (!res.ok) {
      throw new Error(apiUnreachableMessage(`HTTP ${res.status} on /sanctum/csrf-cookie`))
    }
  } catch (err) {
    if (err.message?.includes('Could not reach the API')) throw err
    throw new Error(apiUnreachableMessage(err.message || 'network error'))
  }
}

/** Hide Laravel "route could not be found" dumps on public catalog pages. */
export function catalogErrorMessage(error) {
  if (!error) return ''
  if (error.missingRoute || error.status === 404) return ''
  if (/route .+ could not be found/i.test(String(error.message || ''))) return ''
  return error.message || ''
}

export async function api(path, options = {}) {
  const headers = {
    Accept: 'application/json',
    ...(options.body && !(options.body instanceof FormData)
      ? { 'Content-Type': 'application/json' }
      : {}),
    ...options.headers,
  }

  // An administrator testing another staff member's screens (see AdminLayout).
  const actAs = typeof sessionStorage !== 'undefined' ? sessionStorage.getItem('kibeho.actAs') : null
  if (actAs && path.startsWith('/api/')) headers['X-Act-As'] = actAs

  // Admin screens list unpublished items too; public pages always show what visitors see.
  if (typeof window !== 'undefined' && window.location.pathname.startsWith('/admin')) {
    headers['X-Admin-View'] = '1'
  }

  const xsrf = getCookie('XSRF-TOKEN')
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf

  let response
  try {
    response = await fetch(`${API_BASE}${path}`, {
      credentials: 'include',
      ...options,
      headers,
      body:
        options.body && !(options.body instanceof FormData)
          ? JSON.stringify(options.body)
          : options.body,
    })
  } catch (err) {
    const error = new Error(apiUnreachableMessage(err.message || 'network error'))
    error.status = 0
    throw error
  }

  // The page was open longer than the session: refresh the token and send once more.
  if (response.status === 419 && !options.retried) {
    await ensureCsrf()
    return api(path, { ...options, retried: true })
  }

  if (response.status === 204) return null

  // An editor's save was queued for a publisher, not put live (see notifyFlash).
  if (response.headers.get('X-Review') === 'pending') {
    window.cmsReviewPending = Date.now()
    window.dispatchEvent(new Event('cms:review-changed'))
  }

  const data = await response.json().catch(() => ({}))

  if (!response.ok) {
    const raw = String(data.message || 'Request failed')
    const missingRoute = response.status === 404 && /route .+ could not be found/i.test(raw)
    const writing = String(options.method || 'GET').toUpperCase() !== 'GET'
    const message = !missingRoute
      ? raw
      : writing
        ? 'This could not be saved: the server has not finished updating. Please ask the site developer to complete the update, then try again.'
        : 'This content is not available yet.'
    const error = new Error(message)
    error.status = response.status
    error.errors = data.errors
    error.missingRoute = missingRoute
    throw error
  }

  return data
}
