import { useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@api/client'
import { updateI18n } from '@api/cms'
import { useAuth } from '@context/AuthContext'
import { useLocale } from '@context/LocaleContext'
import FlashMessage from './components/FlashMessage'
import styles from './admin.module.css'

const SCREEN = {
  pages: 'sections', news: 'blog', facilities: 'projects', 'pilgrimage-services': 'services', 'sacred-places': 'main-places',
}
const NAMES = { pages: 'Pages', news: 'News', facilities: 'Accommodation', 'upcoming-pilgrimages': 'Celebrations' }
const NO_SCREEN = ['activities', 'testimonials']
const LABEL = { ok: 'Up to date', missing: 'Missing', outdated: 'Check again' }
const typeName = (type) => NAMES[type] || type.replace(/-/g, ' ').replace(/^./, (c) => c.toUpperCase())

export default function TranslationStatusAdminPage() {
  const { user } = useAuth()
  const { workspaceLocales, reloadI18n } = useLocale()
  const [data, setData] = useState(null)
  const [locale, setLocale] = useState('')
  const [show, setShow] = useState('todo')
  const [flash, setFlash] = useState({ type: 'success', message: '' })
  const [ai, setAi] = useState({ configured: false, text: '' })
  const [glossary, setGlossary] = useState('')
  const [busy, setBusy] = useState({}) // "type|id" → true while drafting
  const [batch, setBatch] = useState(null) // { done, total, failed }
  const stopRef = useRef(false)

  const load = () => api('/api/translation-status').then((next) => {
    setData(next)
    setLocale((current) => current || user?.locales?.find((code) => next.locales.includes(code)) || next.locales[0] || '')
    return next
  })
  useEffect(() => {
    load().catch((err) => setFlash({ type: 'error', message: err.message }))
    api('/api/translation-glossary')
      .then((next) => { setAi(next); setGlossary(next.text || '') })
      .catch(() => {})
  }, [])

  const name = (code) => (workspaceLocales || []).find((item) => item.code === code)?.label || code.toUpperCase()
  const waiting = (item) => (item.waiting || []).includes(locale)
  const rows = useMemo(
    () => (data?.items || []).filter((item) => (show === 'all' ? true : item.status[locale] !== 'ok')),
    [data, show, locale],
  )
  const draftable = rows.filter((item) => item.status[locale] !== 'ok' && !(item.waiting || []).includes(locale))
  const mayConfirm = user?.can_publish || (user?.locales || []).includes(locale)
  const mayPublishLanguages = ['super_admin', 'publisher'].includes(user?.role) || user?.can_publish
  const isPublic = (code) => (data?.public || []).includes(code)
  const total = data?.totals?.[locale]
  const left = total ? total.missing + total.outdated : 0

  const confirm = async (item) => {
    try {
      await api('/api/translation-status/confirm', { method: 'POST', body: { type: item.type, id: item.id, locale } })
      await load()
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  const requestDraft = async (item) => {
    const key = `${item.type}|${item.id}`
    setBusy((prev) => ({ ...prev, [key]: true }))
    try {
      await api('/api/translation-status/ai-draft', { method: 'POST', body: { type: item.type, id: item.id, locale } })
      setData((prev) => ({
        ...prev,
        items: prev.items.map((row) => (row === item ? { ...row, waiting: [...(row.waiting || []), locale] } : row)),
      }))
      window.dispatchEvent(new Event('cms:review-changed'))
    } finally {
      setBusy((prev) => ({ ...prev, [key]: false }))
    }
  }

  const draftOne = async (item) => {
    try {
      await requestDraft(item)
      setFlash({ type: 'success', message: `AI draft of “${item.label}” is waiting for review.` })
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  const draftAll = async () => {
    const queue = [...draftable]
    stopRef.current = false
    let failed = 0
    setBatch({ done: 0, total: queue.length, failed: 0 })
    for (let i = 0; i < queue.length; i += 1) {
      if (stopRef.current) break
      try {
        await requestDraft(queue[i])
      } catch (err) {
        failed += 1
        // Setup or permission problems will not fix themselves on the next item.
        if ([401, 403, 503].includes(err.status)) {
          setFlash({ type: 'error', message: err.message })
          break
        }
      }
      setBatch({ done: i + 1, total: queue.length, failed })
    }
    setBatch(null)
    await load().catch(() => {})
    setFlash((prev) => (prev.type === 'error' && prev.message ? prev : {
      type: failed ? 'error' : 'success',
      message: failed
        ? `${failed} item(s) could not be drafted. Try them again one by one.`
        : 'AI drafts are waiting in Review & publish. Nothing is shown to visitors until a reviewer approves it.',
    }))
  }

  const saveGlossary = async () => {
    try {
      const next = await api('/api/translation-glossary', { method: 'PUT', body: { text: glossary } })
      setAi(next)
      setFlash({ type: 'success', message: 'Glossary saved. The AI uses it for every new draft.' })
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  const setPublic = async (code, on) => {
    const next = on ? [...new Set([...(data.public || []), code])] : (data.public || []).filter((item) => item !== code)
    try {
      await updateI18n({ publicLocales: [data.defaultLocale, ...next] })
      await Promise.all([load(), reloadI18n?.()])
      setFlash({
        type: 'success',
        message: on ? `${name(code)} is now on the public site.` : `${name(code)} is hidden. Visitors only see the finished languages.`,
      })
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  return (
    <div>
      <div className={styles.topbar}><h1>Translation status</h1></div>
      <FlashMessage type={flash.type} message={flash.message} onClear={() => setFlash({ type: 'success', message: '' })} />
      <p className={styles.muted}>
        A language appears on the public site only when every item is translated and approved, so visitors never see mixed languages.
        “Check again” means the original text changed after it was translated.
      </p>
      {!data ? <p className={styles.muted}>Loading…</p> : (
        <>
          <div className={styles.actions} style={{ margin: '1rem 0' }}>
            {data.locales.map((code) => {
              const t = data.totals[code]
              const all = t.ok + t.missing + t.outdated
              return (
                <button key={code} type="button" aria-pressed={locale === code}
                  className={`${styles.btn} ${locale === code ? '' : styles.btnSecondary}`} onClick={() => setLocale(code)}>
                  {`${name(code)}: ${t.ok} of ${all}${isPublic(code) ? '' : ' (hidden)'}`}
                </button>
              )
            })}
          </div>

          {locale ? (
            <div className={styles.card} style={{ marginBottom: '1rem' }}>
              <p style={{ margin: 0 }}>
                <strong>{name(locale)}</strong>{' '}
                {isPublic(locale) ? 'is on the public site.' : 'is hidden from visitors.'}{' '}
                {left ? `${left} item(s) still need a translation or a check.` : 'Every item is translated and approved.'}
              </p>
              {isPublic(locale) && left ? (
                <p className={styles.muted}>Visitors may see English on the unfinished items. Hide this language until it is finished.</p>
              ) : null}
              {mayPublishLanguages ? (
                <div className={styles.actions} style={{ marginTop: '.75rem' }}>
                  {isPublic(locale) ? (
                    <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => setPublic(locale, false)}>
                      Hide from public site
                    </button>
                  ) : (
                    <button type="button" className={styles.btn} disabled={left > 0} onClick={() => setPublic(locale, true)}
                      title={left > 0 ? 'Finish every item first' : undefined}>
                      Show on public site
                    </button>
                  )}
                </div>
              ) : null}
            </div>
          ) : null}

          <div className={styles.card} style={{ marginBottom: '1rem' }}>
            <h2 style={{ marginTop: 0, fontSize: '1.15rem' }}>Translate with AI</h2>
            {ai.configured ? (
              <>
                <p className={styles.muted}>
                  The AI writes a draft for each item. Drafts wait in Review & publish: a reviewer who knows {name(locale)} reads,
                  corrects and approves each one before visitors see it.
                </p>
                <div className={styles.actions}>
                  {batch ? (
                    <>
                      <span>Drafting {batch.done} of {batch.total}…{batch.failed ? ` (${batch.failed} failed)` : ''}</span>
                      <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => { stopRef.current = true }}>
                        Stop
                      </button>
                    </>
                  ) : (
                    <button type="button" className={styles.btn} disabled={!draftable.length || !mayConfirm} onClick={draftAll}>
                      Draft all {draftable.length} with AI
                    </button>
                  )}
                  <Link to="/admin/review" className={`${styles.btn} ${styles.btnSecondary}`} style={{ font: "600 13.33px var(--admin-font, inherit)" }}>Open Review & publish</Link>
                </div>
              </>
            ) : (
              <p className={styles.muted}>
                AI drafts are not set up on this server yet. The developer adds the Sanctuary’s Claude API key (ANTHROPIC_API_KEY) to the server settings.
              </p>
            )}
            <details style={{ marginTop: '1rem' }}>
              <summary>Glossary of Shrine terms</summary>
              <p className={styles.muted}>
                One term per line, for example “Shrine = Heiligtum (de), Ingoro (rw)”. The AI always uses these translations.
              </p>
              <div className={styles.field}>
                <textarea rows={8} value={glossary} onChange={(e) => setGlossary(e.target.value)} readOnly={!user?.can_publish}
                  aria-label="Glossary of Shrine terms" />
              </div>
              {user?.can_publish ? (
                <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={saveGlossary}
                  disabled={glossary === (ai.text || '')}>Save glossary</button>
              ) : null}
            </details>
          </div>

          <label style={{ display: 'block', marginBottom: '.5rem' }}>
            <input type="checkbox" checked={show === 'all'} onChange={(e) => setShow(e.target.checked ? 'all' : 'todo')} /> Show finished items
          </label>
          <div className={styles.card}>
            <table className={styles.table}>
              <thead><tr><th>Item</th><th>Type</th><th>{name(locale)}</th><th /></tr></thead>
              <tbody>
                {rows.map((item) => {
                  const key = `${item.type}|${item.id}`
                  return (
                    <tr key={key}>
                      <td>{item.label}</td>
                      <td>{typeName(item.type)}</td>
                      <td><strong>{waiting(item) ? 'Waiting for review' : LABEL[item.status[locale]]}</strong></td>
                      <td className={styles.actions}>
                        {NO_SCREEN.includes(item.type) ? null : <Link to={`/admin/${SCREEN[item.type] || item.type}`}>Open</Link>}
                        {ai.configured && mayConfirm && item.status[locale] !== 'ok' && !waiting(item) ? (
                          <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} disabled={!!busy[key] || !!batch}
                            onClick={() => draftOne(item)}>
                            {busy[key] ? 'Drafting…' : 'AI draft'}
                          </button>
                        ) : null}
                        {item.status[locale] === 'outdated' && mayConfirm && !waiting(item) ? (
                          <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => confirm(item)}>Still correct</button>
                        ) : null}
                      </td>
                    </tr>
                  )
                })}
                {!rows.length ? <tr><td colSpan={4}>Everything is translated.</td></tr> : null}
              </tbody>
            </table>
          </div>
        </>
      )}
    </div>
  )
}
