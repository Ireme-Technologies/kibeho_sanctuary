import { useEffect, useState } from 'react'
import { useParams } from 'react-router-dom'
import { ArrowLeft, Calendar, Maximize2 } from 'lucide-react'
import LocalizedLink from '@components/LocalizedLink'
import RichText from '@components/ui/RichText'
import ImageLightbox from '@components/ui/ImageLightbox'
import PageLoader from '@components/ui/PageLoader'
import ContentLocaleNotice from '@components/ContentLocaleNotice'
import ShareButtons from '@components/share/ShareButtons'
import PdfViewer from '@components/share/PdfViewer'
import { fetchAnnouncement } from '@api/cms'
import { useLocale } from '@context/LocaleContext'
import { formatLocaleDate } from '@utils/localeDate'
import { applyPageSeo } from '@utils/seo'
import { useTrackView } from '@utils/track'
import styles from './AnnouncementDetailPage.module.css'

export default function AnnouncementDetailPage() {
  const { slug } = useParams()
  const { locale, t } = useLocale()
  const [item, setItem] = useState(undefined)
  const [zoom, setZoom] = useState(false)

  useEffect(() => {
    let live = true
    setItem(undefined)
    fetchAnnouncement(slug, { locale })
      .then((data) => live && setItem(data))
      .catch(() => live && setItem(null))
    return () => {
      live = false
    }
  }, [slug, locale])

  useEffect(() => {
    if (!item) return
    applyPageSeo({
      title: item.title,
      description: item.summary || item.body,
      image: item.image,
      path: window.location.pathname,
    })
  }, [item])

  useTrackView('announcements', item?.id)

  if (item === undefined) return <PageLoader />

  const back = (
    <LocalizedLink to="/announcements" className={styles.back}>
      <ArrowLeft size={16} aria-hidden="true" /> {t('allAnnouncements')}
    </LocalizedLink>
  )

  if (!item) {
    return (
      <section className={styles.section}>
        <div className={`container ${styles.narrow}`}>
          <p className={styles.gone}>{t('announcementGone')}</p>
          {back}
        </div>
      </section>
    )
  }

  const share = (
    <ShareButtons
      type="announcements"
      item={item}
      title={item.title}
      file={item.fileUrl}
      fileName={item.fileName}
      image={item.image}
    />
  )

  return (
    <section className={styles.section}>
      <article className={`container ${styles.narrow}`}>
        {back}
        <header className={styles.head}>
          <p className={styles.meta}>
            <Calendar size={15} aria-hidden="true" />
            {[formatLocaleDate(item.publishedAt, locale), item.category].filter(Boolean).join(' · ')}
          </p>
          <h1 className={styles.title}>{item.title}</h1>
          <ContentLocaleNotice translations={item.translations} />
          {item.summary && !item.body ? <p className={styles.summary}>{item.summary}</p> : null}
        </header>

        {share}

        {item.image && !item.fileUrl ? (
          <figure className={styles.poster}>
            <button type="button" className={styles.posterBtn} onClick={() => setZoom(true)}>
              <img src={item.image} alt={item.title} />
              <span className={styles.zoomHint}>
                <Maximize2 size={15} aria-hidden="true" /> {t('openFullSize')}
              </span>
            </button>
          </figure>
        ) : null}

        {item.fileUrl ? (
          <div className={styles.document}>
            <PdfViewer url={item.fileUrl} title={item.title} />
          </div>
        ) : null}

        {item.body ? <RichText html={item.body} className={styles.text} /> : null}

        <footer className={styles.foot}>{share}</footer>
      </article>

      {item.image ? (
        <ImageLightbox
          open={zoom}
          images={[{ src: item.image, alt: item.title }]}
          index={0}
          onChangeIndex={() => {}}
          onClose={() => setZoom(false)}
        />
      ) : null}
    </section>
  )
}
