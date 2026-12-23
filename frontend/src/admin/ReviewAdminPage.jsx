import { useCallback, useEffect, useState } from 'react'
import { api } from '@api/client'
import { useAuth } from '@context/AuthContext'
import FlashMessage from './components/FlashMessage'
import ApprovalDeputies from './components/ApprovalDeputies'
import { confirmAction } from './components/notify'
import styles from './admin.module.css'

const TYPE = {
  create: 'Added', update: 'Edit', delete: 'Deletion', publish: 'New item', translation: 'Translation', restore: 'Restored',
}
const STATUS = { pending: 'Waiting for review', returned: 'Sent back', published: 'Published', withdrawn: 'Withdrawn' }
const isImage = (value) => /^(https?:\/\/|\/)\S+\.(jpe?g|png|gif|webp|svg)(\?\S*)?$/i.test(value || '')
const shown = (value) =>
  isImage(value) ? <img src={value} alt={value} style={{ maxWidth: 160, maxHeight: 160, objectFit: 'contain' }} /> : value || '—'
const readable = (value) => String(value || '').replace(/[-_.]/g, ' ')

export default function ReviewAdminPage() {
  const { user } = useAuth()
  const canPublish = Boolean(user?.can_publish)
  const [tab, setTab] = useState('open')
  const [items, setItems] = useState(null)
  const [comments, setComments] = useState({})
  const [busy, setBusy] = useState(false)
  const [flash, setFlash] = useState({ type: 'success', message: '' })

  const load = useCallback(
    () => api(`/api/content-changes?status=${tab}`).then(setItems),
    [tab],
  )

  useEffect(() => {
    setItems(null)
    load().catch((err) => setFlash({ type: 'error', message: err.message }))
  }, [load])

  const act = async (item, action, body = {}) => {
    setBusy(true)
    try {
      const result = await api(`/api/content-changes/${item.id}/${action}`, { method: 'POST', body })
      await load()
      window.dispatchEvent(new Event('cms:review-changed'))
      setFlash({ type: 'success', message: result.message })
    } catch (err) {
      if (err.status === 409 && action === 'approve') {
        const ok = await confirmAction({
          title: 'Newer edit found', text: err.message, confirmLabel: 'Publish anyway', icon: 'warning', danger: true,
        })
        if (ok) return act(item, action, { force: true })
      } else {
        setFlash({ type: 'error', message: err.message })
      }
    } finally {
      setBusy(false)
    }
    return undefined
  }

  // Deletions and translations still need a decision one by one.
  const batch = canPublish && tab === 'open'
    ? (items || []).filter((item) => item.status === 'pending' && ['update', 'publish'].includes(item.type)).reverse()
    : []

  const publishAll = async () => {
    const ok = await confirmAction({
      title: 'Publish these changes?',
      text: `${batch.length} edits and new items will go live: ${batch.map((item) => item.label || readable(item.subject)).join(', ')}. Deletions and translations stay here for you to check one by one.`,
      confirmLabel: 'Publish all',
    })
    if (!ok) return
    setBusy(true)
    const failed = []
    for (const item of batch) {
      try {
        await api(`/api/content-changes/${item.id}/approve`, { method: 'POST', body: {} })
      } catch {
        failed.push(item.label || readable(item.subject))
      }
    }
    await load().catch(() => {})
    window.dispatchEvent(new Event('cms:review-changed'))
    setBusy(false)
    setFlash(failed.length
      ? { type: 'error', message: `Not published, please check one by one: ${failed.join(', ')}` }
      : { type: 'success', message: 'Published.' })
  }

  const restore = async (item) => {
    const ok = await confirmAction({
      title: 'Restore the earlier version?',
      text: `“${item.label}” will go back to how it was before this change.`,
      confirmLabel: 'Restore',
    })
    if (ok) act(item, 'restore')
  }

  return (
    <div>
      <div className={styles.topbar}>
        <h1>{canPublish ? 'Review & publish' : 'My changes'}</h1>
        <div className={styles.actions}>
          {[['open', 'Waiting'], ['history', 'History']].map(([key, label]) => (
            <button key={key} type="button" aria-pressed={tab === key}
              className={`${styles.btn} ${tab === key ? '' : styles.btnSecondary}`} onClick={() => setTab(key)}>
              {label}
            </button>
          ))}
        </div>
      </div>
      <FlashMessage type={flash.type} message={flash.message} onClear={() => setFlash({ type: 'success', message: '' })} />
      <p className={styles.muted}>
        {canPublish
          ? 'Work by editors and translators goes live only after you publish it here.'
          : 'Your work goes live after a publisher approves it. Until then, only you see it on the site.'}
      </p>

      {['super_admin', 'publisher'].includes(user?.role) && tab === 'open' ? <ApprovalDeputies /> : null}

      {batch.length > 1 ? (
        <p>
          <button type="button" className={styles.btn} disabled={busy} onClick={publishAll}>
            {`Publish all edits and new items (${batch.length})`}
          </button>
        </p>
      ) : null}

      {items === null ? <p className={styles.muted}>Loading…</p> : null}
      {items?.length === 0 ? <div className={styles.card}><p>{tab === 'open' ? 'Nothing is waiting.' : 'No history yet.'}</p></div> : null}

      {(items || []).map((item) => (
        <section key={item.id} className={styles.card} style={{ marginBottom: '1rem' }}>
          <h2 className={styles.sectionTitle}>{item.label || readable(item.subject)}</h2>
          <p className={styles.muted}>
            {TYPE[item.type] || item.type} · {readable(item.subject)} · {item.author} · {new Date(item.updatedAt).toLocaleString()} ·{' '}
            <strong>{STATUS[item.status]}</strong>
            {item.reviewer && item.reviewer !== item.author ? ` by ${item.reviewer}` : ''}
          </p>
          {item.comment ? <p><strong>Reviewer’s note:</strong> {item.comment}</p> : null}
          {item.type === 'delete' && tab === 'open' ? <p className={styles.error}>This will remove the item from the website.</p> : null}

          {item.diff.length ? (
            <div style={{ overflowX: 'auto' }}>
              <table className={styles.table}>
                <thead><tr><th>Field</th>{item.type === 'publish' ? null : <th>Live now</th>}<th>Proposed</th></tr></thead>
                <tbody>
                  {item.diff.map((row) => (
                    <tr key={row.field}>
                      <td>{readable(row.field)}</td>
                      {item.type === 'publish' ? null : <td style={{ whiteSpace: 'pre-wrap' }}>{shown(row.before)}</td>}
                      <td style={{ whiteSpace: 'pre-wrap' }}>{shown(row.after)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          ) : null}

          {tab === 'open' ? (
            <>
              {canPublish && item.status === 'pending' ? (
                <div className={styles.field} style={{ marginTop: '1rem' }}>
                  <label htmlFor={`note-${item.id}`}>Note to the author (needed to send back)</label>
                  <textarea id={`note-${item.id}`} rows={2} value={comments[item.id] || ''}
                    onChange={(e) => setComments({ ...comments, [item.id]: e.target.value })} />
                </div>
              ) : null}
              <div className={styles.actions} style={{ marginTop: '1rem' }}>
                {canPublish && item.status === 'pending' ? (
                  <>
                    <button type="button" className={styles.btn} disabled={busy} onClick={() => act(item, 'approve')}>
                      {item.type === 'delete' ? 'Approve deletion' : 'Publish'}
                    </button>
                    <button type="button" className={`${styles.btn} ${styles.btnSecondary}`}
                      disabled={busy || !(comments[item.id] || '').trim()}
                      onClick={() => act(item, 'return', { comment: comments[item.id] })}>
                      Send back
                    </button>
                  </>
                ) : null}
                {item.mine || (canPublish && item.status === 'returned') ? (
                  <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} disabled={busy} onClick={() => act(item, 'withdraw')}>
                    Withdraw
                  </button>
                ) : null}
              </div>
            </>
          ) : null}
          {item.canRestore ? (
            <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} disabled={busy} onClick={() => restore(item)}>
              Restore version before this
            </button>
          ) : null}
        </section>
      ))}
    </div>
  )
}
