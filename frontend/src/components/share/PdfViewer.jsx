import { useEffect, useRef, useState } from 'react'
import { useLocale } from '@context/LocaleContext'
import styles from './PdfViewer.module.css'

const MAX_PAGES = 30

let pdfjsPromise
function loadPdfjs() {
  // Loaded only on pages that show a PDF, so the rest of the site stays light.
  pdfjsPromise ||= Promise.all([
    import('pdfjs-dist/legacy/build/pdf.mjs'),
    import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker'),
  ]).then(([pdfjs, { default: PdfWorker }]) => {
    pdfjs.GlobalWorkerOptions.workerPort = new PdfWorker()
    return pdfjs
  })
  return pdfjsPromise
}

/** Renders a PDF page by page, so it can be read on any phone without opening another app. */
export default function PdfViewer({ url, title }) {
  const { t } = useLocale()
  const holder = useRef(null)
  const [state, setState] = useState('loading')
  const [more, setMore] = useState(false)

  useEffect(() => {
    if (!url) return undefined
    let cancelled = false
    let task
    const box = holder.current
    box.replaceChildren()
    setState('loading')
    setMore(false)

    ;(async () => {
      try {
        const pdfjs = await loadPdfjs()
        task = pdfjs.getDocument({ url, isEvalSupported: false })
        const doc = await task.promise
        if (cancelled) return
        const count = Math.min(doc.numPages, MAX_PAGES)
        const width = Math.max(box.clientWidth, 280)
        const ratio = Math.min(window.devicePixelRatio || 1, 2)
        for (let n = 1; n <= count; n += 1) {
          const page = await doc.getPage(n)
          if (cancelled) return
          const base = page.getViewport({ scale: 1 })
          const viewport = page.getViewport({ scale: (width / base.width) * ratio })
          const canvas = document.createElement('canvas')
          canvas.width = Math.floor(viewport.width)
          canvas.height = Math.floor(viewport.height)
          canvas.className = styles.page
          canvas.setAttribute('role', 'img')
          canvas.setAttribute('aria-label', `${title || 'PDF'} — ${n}/${doc.numPages}`)
          box.appendChild(canvas)
          await page.render({ canvasContext: canvas.getContext('2d'), viewport, canvas }).promise
          if (n === 1 && !cancelled) setState('ready')
        }
        if (!cancelled) setMore(doc.numPages > MAX_PAGES)
      } catch {
        if (!cancelled) setState('failed')
      }
    })()

    return () => {
      cancelled = true
      task?.destroy?.()
    }
  }, [url, title])

  return (
    <div className={styles.viewer}>
      {state === 'loading' ? <p className={styles.note}>{t('pdfOpening')}</p> : null}
      {state === 'failed' ? <p className={styles.note}>{t('pdfFailed')}</p> : null}
      <div ref={holder} className={styles.pages} />
      {more ? <p className={styles.note}>{t('pdfMorePages')}</p> : null}
    </div>
  )
}

/** Draws page 1 of a PDF as a picture (used in the admin to make a cover for link previews). */
export async function pdfFirstPageImage(url, width = 1200) {
  const pdfjs = await loadPdfjs()
  const task = pdfjs.getDocument({ url, isEvalSupported: false })
  try {
    const doc = await task.promise
    const page = await doc.getPage(1)
    const base = page.getViewport({ scale: 1 })
    const viewport = page.getViewport({ scale: width / base.width })
    const canvas = document.createElement('canvas')
    canvas.width = Math.floor(viewport.width)
    canvas.height = Math.floor(viewport.height)
    const ctx = canvas.getContext('2d')
    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    await page.render({ canvasContext: ctx, viewport, canvas }).promise
    return await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.88))
  } finally {
    task.destroy()
  }
}
