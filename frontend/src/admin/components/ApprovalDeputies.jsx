import { useEffect, useState } from 'react'
import { api } from '@api/client'
import styles from '../admin.module.css'

const ROLE = { editor: 'Editor', translator: 'Translator', media_manager: 'Media manager', pilgrim_office: 'Pilgrim office' }
const active = (row) => row.approver_until && new Date(row.approver_until) > new Date()

/** A publisher lets someone approve in their absence, until a date they choose. */
export default function ApprovalDeputies() {
  const [people, setPeople] = useState([])
  const [userId, setUserId] = useState('')
  const [until, setUntil] = useState('')
  const [message, setMessage] = useState('')

  const load = () => api('/api/deputies').then(setPeople).catch((err) => setMessage(err.message))
  useEffect(() => { load() }, [])

  const run = async (request) => {
    try {
      const result = await request()
      setMessage(result.message)
      setUserId('')
      setUntil('')
      load()
    } catch (err) {
      setMessage(err.message)
    }
  }

  const deputies = people.filter(active)
  const tomorrow = new Date(Date.now() + 86400000).toISOString().slice(0, 10)

  return (
    <section className={styles.card} style={{ marginBottom: '1.5rem' }}>
      <h2 className={styles.sectionTitle}>Approval in your absence</h2>
      <p className={styles.muted}>Choose who may approve and publish while you are away. Their rights end on the date you set.</p>
      {deputies.length ? (
        <ul>
          {deputies.map((row) => (
            <li key={row.id} style={{ marginBottom: '0.4rem' }}>
              {row.name} ({ROLE[row.role] || row.role}) until {new Date(row.approver_until).toLocaleDateString(undefined, { timeZone: 'UTC' })}{' '}
              <button type="button" className={`${styles.btn} ${styles.btnSecondary}`}
                onClick={() => run(() => api(`/api/deputies/${row.id}`, { method: 'DELETE' }))}>
                End now
              </button>
            </li>
          ))}
        </ul>
      ) : <p>No one is approving for you at the moment.</p>}
      <div className={styles.actions} style={{ alignItems: 'flex-end', flexWrap: 'wrap' }}>
        <div className={styles.field}>
          <label htmlFor="deputy-user">Person</label>
          <select id="deputy-user" value={userId} onChange={(e) => setUserId(e.target.value)}>
            <option value="">Choose…</option>
            {people.map((row) => <option key={row.id} value={row.id}>{row.name} ({ROLE[row.role] || row.role})</option>)}
          </select>
        </div>
        <div className={styles.field}>
          <label htmlFor="deputy-until">Until</label>
          <input id="deputy-until" type="date" min={tomorrow} value={until} onChange={(e) => setUntil(e.target.value)} />
        </div>
        <button type="button" className={styles.btn} disabled={!userId || !until}
          onClick={() => run(() => api('/api/deputies', { method: 'POST', body: { user_id: Number(userId), until } }))}>
          Allow to approve
        </button>
      </div>
      {message ? <p className={styles.muted}>{message}</p> : null}
    </section>
  )
}
