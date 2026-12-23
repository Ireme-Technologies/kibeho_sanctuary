import { useState } from 'react'
import { Check, Download, Facebook, Link2, Share2 } from 'lucide-react'
import { useLocale } from '@context/LocaleContext'
import { copyText } from '@utils/payments'
import { shareLink, track } from '@utils/track'
import styles from './ShareButtons.module.css'

function WhatsAppIcon() {
  return (
    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="currentColor">
      <path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.64.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35zM12.05 21.5h-.01a9.4 9.4 0 0 1-4.8-1.31l-.34-.2-3.57.93.95-3.48-.22-.36A9.42 9.42 0 0 1 12.05 2.6c2.52 0 4.88.98 6.66 2.76a9.36 9.36 0 0 1 2.76 6.66c0 5.2-4.23 9.43-9.42 9.43zm8.02-17.45A11.26 11.26 0 0 0 12.05.75C5.8.75.72 5.83.72 12.08c0 2 .52 3.95 1.51 5.67L.63 23.25l5.63-1.48a11.3 11.3 0 0 0 5.79 1.47c6.24 0 11.32-5.08 11.33-11.33a11.26 11.26 0 0 0-3.31-8.01z" />
    </svg>
  )
}

/**
 * WhatsApp, share, copy and download, each one counted for the Statistics page.
 * type: the API type ('announcements', 'news', …); item needs id and slug.
 */
export default function ShareButtons({ type, item, title, file, fileName, image, compact = false }) {
  const { locale, t } = useLocale()
  const [copied, setCopied] = useState(false)
  if (!item?.id || !item?.slug) return null

  const text = title || item.title || ''
  const link = (via) => shareLink(type, item.slug, locale, via)
  const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function'

  const shareOn = (channel) => track(type, item.id, 'share', { channel })

  const nativeShare = async () => {
    try {
      await navigator.share({ title: text, text, url: link('shared') })
      shareOn('native')
    } catch {
      /* the visitor closed the share sheet */
    }
  }

  const copy = async () => {
    if (await copyText(link('shared'))) {
      shareOn('copy')
      setCopied(true)
      window.setTimeout(() => setCopied(false), 1800)
    }
  }

  const downloadFile = file || image
  const downloadLabel = file ? t('downloadPdf') : t('downloadImage')

  return (
    <div className={`${styles.bar} ${compact ? styles.compact : ''}`}>
      <a
        className={`${styles.btn} ${styles.whatsapp}`}
        href={`https://wa.me/?text=${encodeURIComponent(`${text}\n${link('whatsapp')}`)}`}
        target="_blank"
        rel="noopener noreferrer"
        onClick={() => shareOn('whatsapp')}
      >
        <WhatsAppIcon /> <span>{t('shareWhatsapp')}</span>
      </a>
      {canShare ? (
        <button type="button" className={styles.btn} onClick={nativeShare}>
          <Share2 size={17} /> <span>{t('shareMore')}</span>
        </button>
      ) : (
        <a
          className={styles.btn}
          href={`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link('facebook'))}`}
          target="_blank"
          rel="noopener noreferrer"
          onClick={() => shareOn('facebook')}
        >
          <Facebook size={17} /> <span>Facebook</span>
        </a>
      )}
      <button type="button" className={styles.btn} onClick={copy} aria-live="polite">
        {copied ? <Check size={17} /> : <Link2 size={17} />}
        <span>{copied ? t('linkCopied') : t('copyLink')}</span>
      </button>
      {downloadFile ? (
        <a
          className={`${styles.btn} ${styles.download}`}
          href={downloadFile}
          download={fileName || ''}
          onClick={() => track(type, item.id, 'download')}
        >
          <Download size={17} /> <span>{downloadLabel}</span>
        </a>
      ) : null}
    </div>
  )
}
