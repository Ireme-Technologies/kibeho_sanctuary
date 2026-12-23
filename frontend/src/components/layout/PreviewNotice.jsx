import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from '@api/client'
import { useAuth } from '@context/AuthContext'
import styles from './PreviewNotice.module.css'

/**
 * Editors and translators see their own waiting edits on the public site.
 * Say so, or the page looks published to them when visitors still see the old one.
 */
export default function PreviewNotice() {
  const { user } = useAuth()
  const [waiting, setWaiting] = useState(0)
  const previews = ['editor', 'translator'].includes(user?.role)

  useEffect(() => {
    if (!previews) return undefined
    const load = () =>
      api('/api/content-changes/count')
        .then((data) => setWaiting(data.waiting || 0))
        .catch(() => {})
    load()
    window.addEventListener('focus', load)
    return () => window.removeEventListener('focus', load)
  }, [previews])

  if (!previews || !waiting) return null

  return (
    <div className={styles.notice} role="status">
      <span>
        {waiting === 1
          ? 'Preview: 1 of your changes is not public yet. Visitors still see the earlier version.'
          : `Preview: ${waiting} of your changes are not public yet. Visitors still see the earlier version.`}
      </span>
      <Link to="/admin/review">My changes</Link>
    </div>
  )
}
