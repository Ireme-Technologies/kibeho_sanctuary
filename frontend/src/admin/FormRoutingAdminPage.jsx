import { useEffect, useState } from 'react'
import { api } from '@api/client'
import FlashMessage from './components/FlashMessage'
import styles from './admin.module.css'

const FORMS = [
  ['mass', 'Mass requests'], ['candle', 'Light a candle'], ['prayer', 'Prayer intentions'], ['testimony', 'Testimonies'],
  ['donation', 'Donations'], ['project', 'Project gifts'], ['partnership', 'Partnerships'], ['pilgrimage', 'Pilgrimage registrations'],
  ['group', 'Group visits'], ['visit', 'Visits'], ['accommodation', 'Accommodation questions'], ['general', 'General contact'],
]

export default function FormRoutingAdminPage() {
  const [routing, setRouting] = useState({})
  const [flash, setFlash] = useState({ type: 'success', message: '' })

  useEffect(() => {
    api('/api/form-routing').then((data) => setRouting(data || {})).catch((err) => setFlash({ type: 'error', message: err.message }))
  }, [])

  const save = async (e) => {
    e.preventDefault()
    try {
      await api('/api/form-routing', { method: 'PUT', body: { routing } })
      setFlash({ type: 'success', message: 'Form recipients saved.' })
    } catch (err) {
      setFlash({ type: 'error', message: err.message })
    }
  }

  return (
    <div>
      <div className={styles.topbar}><h1>Form recipients</h1></div>
      <FlashMessage type={flash.type} message={flash.message} onClear={() => setFlash({ type: 'success', message: '' })} />
      <p className={styles.muted}>Choose who is emailed for each form. Left empty, it goes to the main contact address. All requests also appear under Enquiries.</p>
      <form className={`${styles.card} ${styles.form}`} onSubmit={save}>
        {FORMS.map(([key, label]) => (
          <div className={styles.field} key={key}>
            <label htmlFor={`route-${key}`}>{label}</label>
            <input id={`route-${key}`} type="email" value={routing[key] || ''} onChange={(e) => setRouting({ ...routing, [key]: e.target.value })} />
          </div>
        ))}
        <div className={styles.actions}><button type="submit" className={styles.btn}>Save</button></div>
      </form>
    </div>
  )
}
