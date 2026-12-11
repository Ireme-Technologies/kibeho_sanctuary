import { useEffect, useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@api/client'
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
  const { workspaceLocales } = useLocale()
  const [data, setData] = useState(null)
  const [locale, setLocale] = useState('')
  const [show, setShow] = useState('todo')
  const [flash, setFlash] = useState({ type: 'success', message: '' })

  const load = () => api('/api/translation-status').then((next) => {
    setData(next)
    setLocale((current) => current || user?.locales?.find((code) => next.locales.includes(code)) || next.locales[0] || '')
  })
  useEffect(() => {
    load().catch((err) => setFlash({ type: 'error', message: err.message }))
  }, [])

  const name = (code) => (workspaceLocales || []).find((item) => item.code === code)?.label || code.toUpperCase()
  const rows = useMemo(
    () => (data?.items || []).filter((item) => (show === 'all' ? true : item.status[locale] !== 'ok')),
    [data, show, locale],
  )
  const mayConfirm = user?.can_publish || (user?.locales || []).includes(locale)

  const confirm = async (item) => {
    try {
      await api('/api/translation-status/confirm', { method: 'POST', body: { type: item.type, id: item.id, locale } })
      await load()
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  return (
    <div>
      <div className={styles.topbar}><h1>Translation status</h1></div>
      <FlashMessage type={flash.type} message={flash.message} onClear={() => setFlash({ type: 'success', message: '' })} />
      <p className={styles.muted}>
        “Check again” means the original text changed after it was translated. Visitors see {data ? name(data.defaultLocale) : 'the main language'} where a translation is missing.
      </p>
      {!data ? <p className={styles.muted}>Loading…</p> : (
        <>
          <div className={styles.actions} style={{ margin: '1rem 0' }}>
            {data.locales.map((code) => {
              const total = data.totals[code]
              const all = total.ok + total.missing + total.outdated
              return (
                <button key={code} type="button" aria-pressed={locale === code}
                  className={`${styles.btn} ${locale === code ? '' : styles.btnSecondary}`} onClick={() => setLocale(code)}>
                  {name(code)}: {total.ok} of {all}
                </button>
              )
            })}
            <label>
              <input type="checkbox" checked={show === 'all'} onChange={(e) => setShow(e.target.checked ? 'all' : 'todo')} /> Show finished items
            </label>
          </div>
          <div className={styles.card}>
            <table className={styles.table}>
              <thead><tr><th>Item</th><th>Type</th><th>{name(locale)}</th><th /></tr></thead>
              <tbody>
                {rows.map((item) => (
                  <tr key={`${item.type}-${item.id}`}>
                    <td>{item.label}</td>
                    <td>{typeName(item.type)}</td>
                    <td><strong>{LABEL[item.status[locale]]}</strong></td>
                    <td className={styles.actions}>
                      {NO_SCREEN.includes(item.type) ? null : <Link to={`/admin/${SCREEN[item.type] || item.type}`}>Open</Link>}
                      {item.status[locale] === 'outdated' && mayConfirm ? (
                        <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => confirm(item)}>Still correct</button>
                      ) : null}
                    </td>
                  </tr>
                ))}
                {!rows.length ? <tr><td colSpan={4}>Everything is translated.</td></tr> : null}
              </tbody>
            </table>
          </div>
        </>
      )}
    </div>
  )
}
