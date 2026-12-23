import { useEffect, useState } from 'react'
import { FileText, Pin } from 'lucide-react'
import PageHeader from '@components/ui/PageHeader'
import LocalizedLink from '@components/LocalizedLink'
import { fetchAnnouncements } from '@api/cms'
import { useLocale } from '@context/LocaleContext'
import { formatLocaleDate } from '@utils/localeDate'
import { stripHtml } from '@utils/seo'
import styles from './AnnouncementsPage.module.css'

export function AnnouncementCard({ item, locale, t }) {
  return (
    <LocalizedLink to={`/announcements/${item.slug}`} className={styles.card}>
      <div className={styles.thumb}>
        {item.image ? (
          <img src={item.image} alt="" loading="lazy" />
        ) : (
          <span className={styles.fileIcon}>
            <FileText size={42} aria-hidden="true" />
          </span>
        )}
        {item.isPinned ? (
          <span className={styles.pin}>
            <Pin size={13} aria-hidden="true" /> {t('announcement')}
          </span>
        ) : null}
      </div>
      <div className={styles.body}>
        <p className={styles.meta}>
          {[formatLocaleDate(item.publishedAt, locale), item.category].filter(Boolean).join(' · ')}
        </p>
        <h2 className={styles.title}>{item.title}</h2>
        {item.summary ? <p className={styles.summary}>{stripHtml(item.summary)}</p> : null}
        {item.fileUrl ? (
          <span className={styles.badge}>
            <FileText size={14} aria-hidden="true" /> PDF
          </span>
        ) : null}
      </div>
    </LocalizedLink>
  )
}

export default function AnnouncementsPage() {
  const { locale, t } = useLocale()
  const [items, setItems] = useState(null)

  useEffect(() => {
    let live = true
    fetchAnnouncements({ locale })
      .then((data) => live && setItems(Array.isArray(data) ? data : []))
      .catch(() => live && setItems([]))
    return () => {
      live = false
    }
  }, [locale])

  const sorted = (items || []).slice().sort((a, b) => Number(b.isPinned) - Number(a.isPinned))

  return (
    <>
      <PageHeader title={t('announcements')} />
      <section className={styles.section}>
        <div className="container">
          <p className={styles.intro}>{t('announcementsIntro')}</p>
          {items && !sorted.length ? <p className={styles.empty}>{t('noAnnouncements')}</p> : null}
          <div className={styles.grid}>
            {sorted.map((item) => (
              <AnnouncementCard key={item.id} item={item} locale={locale} t={t} />
            ))}
          </div>
        </div>
      </section>
    </>
  )
}
