import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import {
  createAnnouncement,
  deleteAnnouncement,
  fetchAnnouncements,
  updateAnnouncement,
  uploadMedia,
} from '@api/cms'
import { api } from '@api/client'
import { useLocale } from '@context/LocaleContext'
import { pdfFirstPageImage } from '@components/share/PdfViewer'
import Modal from './components/Modal'
import ImageField from './components/ImageField'
import RichTextEditor from './components/RichTextEditor'
import FlashMessage from './components/FlashMessage'
import { confirmDelete } from './components/confirmDelete'
import LocaleTabs, { getLocaleField, setLocaleField, splitTranslationsPayload } from './components/LocaleTabs'
import { LocaleColumnHeaders, LocaleColumnCells } from './components/LocaleColumns'
import ListTitle from './components/ListTitle'
import styles from './admin.module.css'

const LOCALE_FIELDS = ['title', 'summary', 'body', 'category']
const CATEGORIES = ['Programme', 'Liturgy', 'Pilgrimage', 'Notice', 'Press release', 'Pastoral letter']

const today = () => new Date().toISOString().slice(0, 10)

const empty = () => ({
  title: '',
  summary: '',
  body: '',
  category: 'Programme',
  image: '',
  file_url: '',
  file_name: '',
  published_at: today(),
  pinned_until: '',
  is_published: true,
  translations: {},
})

function FileField({ value, name, onChange }) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  const upload = async (file) => {
    if (!file) return
    setError('')
    if (file.type !== 'application/pdf') {
      setError('Choose a PDF file. For a picture, use the poster field above.')
      return
    }
    setBusy(true)
    try {
      const result = await uploadMedia(file, 'announcements')
      onChange(result.url, file.name)
    } catch (err) {
      setError(err.errors?.file?.[0] || err.message || 'Upload failed')
    } finally {
      setBusy(false)
    }
  }

  return (
    <div className={styles.field}>
      <label>PDF document (optional)</label>
      <p className={styles.muted}>Visitors read it on the page, page by page, and can download it. Up to 15 MB.</p>
      {value ? (
        <p>
          <a href={value} target="_blank" rel="noopener noreferrer">{name || value.split('/').pop()}</a>{' '}
          <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => onChange('', '')}>
            Remove PDF
          </button>
        </p>
      ) : null}
      <input type="file" accept="application/pdf" disabled={busy} onChange={(e) => upload(e.target.files?.[0])} />
      {busy ? <p className={styles.muted}>Uploading…</p> : null}
      {error ? <p className={styles.error}>{error}</p> : null}
    </div>
  )
}

export default function AnnouncementsAdminPage() {
  const { defaultLocale, workspaceLocales } = useLocale()
  const [items, setItems] = useState([])
  const [form, setForm] = useState(empty)
  const [localeTab, setLocaleTab] = useState(defaultLocale || 'en')
  const [editingId, setEditingId] = useState(null)
  const [open, setOpen] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [flash, setFlash] = useState({ type: 'success', message: '' })
  const [saving, setSaving] = useState(false)
  const [working, setWorking] = useState('')

  const load = async () => setItems(await fetchAnnouncements())
  useEffect(() => {
    load().catch((err) => setFlash({ type: 'error', message: err.message || 'Failed to load announcements' }))
  }, [])

  const openCreate = () => {
    setEditingId(null)
    setForm(empty())
    setLocaleTab(defaultLocale || 'en')
    setError('')
    setNotice('')
    setOpen(true)
  }

  const openEdit = (item, localeCode) => {
    setEditingId(item.id)
    setForm({
      title: item.title || '',
      summary: item.summary || '',
      body: item.body || '',
      category: item.category || '',
      image: item.image || '',
      file_url: item.fileUrl || '',
      file_name: item.fileName || '',
      published_at: item.publishedAt || '',
      pinned_until: item.pinnedUntil || '',
      is_published: item.isPublished !== false,
      translations: item.translations || {},
    })
    setLocaleTab(localeCode || defaultLocale || 'en')
    setError('')
    setNotice('')
    setOpen(true)
  }

  const payload = () => {
    const { translations: _t, ...rest } = form
    return {
      ...rest,
      pinned_until: form.pinned_until || null,
      published_at: form.published_at || null,
      translations: splitTranslationsPayload(form, LOCALE_FIELDS, defaultLocale),
    }
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    if (!form.image && !form.file_url && !form.body) {
      setError('Add a poster picture, a PDF or some text.')
      return
    }
    setSaving(true)
    setError('')
    try {
      if (editingId) await updateAnnouncement(editingId, payload())
      else await createAnnouncement(payload())
      setOpen(false)
      await load()
      setFlash({ type: 'success', message: editingId ? 'Announcement updated.' : 'Announcement added.' })
    } catch (err) {
      setError(err.message || 'Save failed')
    } finally {
      setSaving(false)
    }
  }

  const handleDelete = async (id) => {
    if (!(await confirmDelete('Delete this announcement?'))) return
    try {
      await deleteAnnouncement(id)
      await load()
      setFlash({ type: 'success', message: 'Announcement deleted.' })
    } catch (err) {
      setFlash({ type: 'error', message: err.message || 'Failed to delete.' })
    }
  }

  /** A PDF without a picture: draw page 1 so WhatsApp and Facebook show a preview. */
  const makeCover = async (url = form.file_url, name = form.file_name) => {
    setWorking('cover')
    setError('')
    try {
      const blob = await pdfFirstPageImage(url)
      const file = new File([blob], `${(name || 'announcement').replace(/\.pdf$/i, '')}-cover.jpg`, { type: 'image/jpeg' })
      const result = await uploadMedia(file, 'announcements')
      setForm((f) => ({ ...f, image: result.url }))
      setNotice('The first page of the PDF is now the picture shown in WhatsApp and Facebook previews.')
    } catch (err) {
      setError(err.message || 'Could not make a picture from the PDF.')
    } finally {
      setWorking('')
    }
  }

  const readText = async () => {
    const url = form.file_url || form.image
    setWorking('read')
    setError('')
    setNotice('')
    try {
      const result = await api('/api/ai/read-poster', { method: 'POST', body: { url } })
      const codes = (workspaceLocales || []).map((l) => l.code)
      const target = codes.includes(result.language) ? result.language : localeTab
      setForm((f) => {
        let next = f
        const fill = (code) => {
          if (result.title) next = setLocaleField(next, 'title', code, result.title, defaultLocale)
          if (result.summary) next = setLocaleField(next, 'summary', code, `<p>${result.summary}</p>`, defaultLocale)
          if (result.body) next = setLocaleField(next, 'body', code, result.body, defaultLocale)
        }
        fill(target)
        // Visitors in the main language see the original until it is translated.
        if (target !== defaultLocale && !next.title) fill(defaultLocale)
        return next
      })
      setLocaleTab(target)
      setNotice('The text was read from the file. Please check every word, date and time before saving.')
    } catch (err) {
      setError(err.message || 'The text could not be read.')
    } finally {
      setWorking('')
    }
  }

  const pinnedNow = (item) => item.isPinned

  return (
    <div>
      <div className={styles.topbar}>
        <h1>Announcements</h1>
        <button type="button" className={styles.btn} onClick={openCreate}>Add announcement</button>
      </div>
      <FlashMessage type={flash.type} message={flash.message} onClear={() => setFlash({ type: 'success', message: '' })} />
      <p className={styles.langLegend}>
        Official notices and programmes, as a poster picture, a PDF or text. Each one gets its own page with
        WhatsApp, share and download buttons. Views, shares and downloads are on the{' '}
        <Link to="/admin/statistics">Statistics</Link> page.
      </p>
      <div className={styles.card}>
        <table className={styles.table}>
          <thead>
            <tr>
              <th>Picture</th>
              <th>Title</th>
              <LocaleColumnHeaders defaultLocale={defaultLocale} />
              <th>Date</th>
              <th>Home page</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {items.map((item) => (
              <tr key={item.id}>
                <td>{item.image ? <img className={styles.thumb} src={item.image} alt="" /> : item.fileUrl ? 'PDF' : '—'}</td>
                <td>
                  <ListTitle
                    title={item.title}
                    onEdit={() => openEdit(item)}
                    onDelete={() => handleDelete(item.id)}
                    viewHref={item.slug ? `/announcements/${item.slug}` : null}
                  />
                </td>
                <LocaleColumnCells item={item} fields={LOCALE_FIELDS} defaultLocale={defaultLocale} onEditLocale={(code) => openEdit(item, code)} />
                <td>{item.publishedAt || '—'}</td>
                <td>{pinnedNow(item) ? `Until ${item.pinnedUntil}` : '—'}</td>
                <td>{item.isPublished ? (item.publishedAt > today() ? `From ${item.publishedAt}` : 'Public') : 'Hidden'}</td>
              </tr>
            ))}
            {!items.length ? (
              <tr>
                <td colSpan={7}>No announcements yet.</td>
              </tr>
            ) : null}
          </tbody>
        </table>
      </div>

      <Modal open={open} title={editingId ? 'Edit announcement' : 'Add announcement'} onClose={() => setOpen(false)} wide>
        <form className={styles.form} onSubmit={handleSubmit}>
          <ImageField
            label="Poster or picture"
            value={form.image}
            onChange={(url) => setForm({ ...form, image: url })}
            folder="announcements"
            hint="Upload the poster as it is, any shape: it is shown whole and used for the WhatsApp preview."
          />
          <FileField
            value={form.file_url}
            name={form.file_name}
            onChange={(url, name) => {
              setForm((f) => ({ ...f, file_url: url, file_name: name }))
              if (url && !form.image) makeCover(url, name)
            }}
          />
          {form.file_url && form.image ? (
            <p className={styles.muted}>
              With a PDF, visitors read the PDF; the picture is used for the card and link previews.{' '}
              <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} disabled={Boolean(working)} onClick={() => makeCover()}>
                {working === 'cover' ? 'Drawing…' : 'Use the first PDF page as the picture'}
              </button>
            </p>
          ) : null}
          {form.file_url || form.image ? (
            <div className={styles.field}>
              <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} disabled={Boolean(working)} onClick={readText}>
                {working === 'read' ? 'Reading… (up to a minute)' : 'Read the text from the file (AI)'}
              </button>
              <p className={styles.muted}>
                Typed text lets Google find the announcement and lets it be translated. The AI copies the words in
                their own language; always check them.
              </p>
            </div>
          ) : null}
          {notice ? <p className={styles.muted}><strong>{notice}</strong></p> : null}

          <LocaleTabs value={localeTab} onChange={setLocaleTab} defaultLocale={defaultLocale} form={form} setForm={setForm} fields={LOCALE_FIELDS} />
          <div className={styles.field}>
            <label>Title</label>
            <input
              value={getLocaleField(form, 'title', localeTab, defaultLocale)}
              onChange={(e) => setForm(setLocaleField(form, 'title', localeTab, e.target.value, defaultLocale))}
              required={localeTab === defaultLocale}
            />
          </div>
          <div className={styles.field}>
            <label>Short summary</label>
            <p className={styles.muted}>One or two sentences, shown on cards and in link previews.</p>
            <RichTextEditor
              value={getLocaleField(form, 'summary', localeTab, defaultLocale)}
              onChange={(html) => setForm(setLocaleField(form, 'summary', localeTab, html, defaultLocale))}
            />
          </div>
          <div className={styles.field}>
            <label>Full text (optional)</label>
            <RichTextEditor
              value={getLocaleField(form, 'body', localeTab, defaultLocale)}
              onChange={(html) => setForm(setLocaleField(form, 'body', localeTab, html, defaultLocale))}
            />
          </div>
          <div className={styles.fieldRow}>
            <div className={styles.field}>
              <label>Category</label>
              <input
                list="announcement-categories"
                value={getLocaleField(form, 'category', localeTab, defaultLocale)}
                onChange={(e) => setForm(setLocaleField(form, 'category', localeTab, e.target.value, defaultLocale))}
              />
              <datalist id="announcement-categories">
                {CATEGORIES.map((c) => <option key={c} value={c} />)}
              </datalist>
            </div>
            <div className={styles.field}>
              <label>Date</label>
              <input type="date" value={form.published_at || ''} onChange={(e) => setForm({ ...form, published_at: e.target.value })} />
              <p className={styles.muted}>A future date keeps it hidden until that day.</p>
            </div>
            <div className={styles.field}>
              <label>Show on the home page until</label>
              <input type="date" value={form.pinned_until || ''} min={today()} onChange={(e) => setForm({ ...form, pinned_until: e.target.value })} />
              <p className={styles.muted}>Leave empty to show it only on the Announcements page.</p>
            </div>
          </div>
          <label>
            <input type="checkbox" checked={form.is_published} onChange={(e) => setForm({ ...form, is_published: e.target.checked })} /> Published
          </label>
          {error ? <p className={styles.error}>{error}</p> : null}
          <div className={styles.actions}>
            <button className={styles.btn} type="submit" disabled={saving || Boolean(working)}>{saving ? 'Saving…' : 'Save'}</button>
            <button type="button" className={`${styles.btn} ${styles.btnSecondary}`} onClick={() => setOpen(false)}>Cancel</button>
          </div>
        </form>
      </Modal>
    </div>
  )
}
