import { useCallback, useEffect, useState } from 'react'
import { fetchMedia } from '@api/cms'
import styles from '../admin.module.css'

export const LIBRARY_PAGE_SIZE = 20

/**
 * Loads the media library a page at a time (newest first) only while the
 * picker is open, so the admin never downloads the whole library at once.
 * type: 'image' | 'video' | 'visual' (images and videos)
 */
export function useMediaLibrary(open, type = 'image') {
  const [items, setItems] = useState([])
  const [page, setPage] = useState(1)
  const [lastPage, setLastPage] = useState(1)
  const [total, setTotal] = useState(0)
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')

  const load = useCallback(
    async (target) => {
      setLoading(true)
      setError('')
      try {
        const res = await fetchMedia({ type, per_page: LIBRARY_PAGE_SIZE, page: target })
        setItems(res.data || [])
        setPage(res.page || target)
        setLastPage(res.lastPage || 1)
        setTotal(res.total || 0)
      } catch (err) {
        setError(err.message || 'Failed to load media library')
      } finally {
        setLoading(false)
      }
    },
    [type]
  )

  useEffect(() => {
    if (open) load(1)
  }, [open, load])

  return { items, page, lastPage, total, loading, error, goTo: load }
}

export function MediaPager({ library }) {
  const { page, lastPage, total, loading, goTo } = library
  if (lastPage <= 1) return null
  return (
    <div className={styles.mediaPager}>
      <button
        type="button"
        className={`${styles.btn} ${styles.btnSecondary}`}
        disabled={loading || page <= 1}
        onClick={() => goTo(page - 1)}
      >
        Previous
      </button>
      <span className={styles.muted}>{`Page ${page} of ${lastPage} · ${total} files`}</span>
      <button
        type="button"
        className={`${styles.btn} ${styles.btnSecondary}`}
        disabled={loading || page >= lastPage}
        onClick={() => goTo(page + 1)}
      >
        Next
      </button>
    </div>
  )
}
