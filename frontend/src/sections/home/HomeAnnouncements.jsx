import { useEffect, useState } from 'react'
import { ArrowRight, FileText, Megaphone } from 'lucide-react'
import LocalizedLink from '@components/LocalizedLink'
import { fetchAnnouncements } from '@api/cms'
import { useLocale } from '@context/LocaleContext'
import { formatLocaleDate } from '@utils/localeDate'
import styles from './HomeAnnouncements.module.css'

/** Pinned announcements, shown under the hero until their end date. */
export default function HomeAnnouncements() {
  const { locale, t } = useLocale()
  const [items, setItems] = useState([])

  useEffect(() => {
    let live = true
    fetchAnnouncements({ locale, pinned: 1 })
      .then((data) => live && setItems(Array.isArray(data) ? data.slice(0, 3) : []))
      .catch(() => live && setItems([]))
    return () => {
      live = false
    }
  }, [locale])

  if (!items.length) return null

  return (
    <section className={styles.band} aria-label={t('announcements')}>
      <div className={`container ${styles.inner}`}>
        <p className={styles.label}>
          <Megaphone size={18} aria-hidden="true" /> {t('announcements')}
        </p>
        <ul className={styles.list}>
          {items.map((item) => (
            <li key={item.id}>
              <LocalizedLink to={`/announcements/${item.slug}`} className={styles.item}>
                <span className={styles.thumb}>
                  {item.image ? <img src={item.image} alt="" /> : <FileText size={22} aria-hidden="true" />}
                </span>
                <span className={styles.text}>
                  <strong>{item.title}</strong>
                  <small>{formatLocaleDate(item.publishedAt, locale)}</small>
                </span>
                <ArrowRight size={18} className={styles.arrow} aria-hidden="true" />
              </LocalizedLink>
            </li>
          ))}
        </ul>
        <LocalizedLink to="/announcements" className={styles.all}>
          {t('allAnnouncements')}
        </LocalizedLink>
      </div>
    </section>
  )
}
