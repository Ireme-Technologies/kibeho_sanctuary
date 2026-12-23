import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { BookOpen, ChevronDown, ExternalLink, LogOut, UserRound } from 'lucide-react'
import { api } from '@api/client'
import { useAuth } from '@context/AuthContext'
import { useContent } from '@context/ContentContext'
import styles from './admin.module.css'
import AdminLanguageSwitch from './i18n/AdminLanguageSwitch'
import { useAdminLanguage, useAdminTranslation } from './i18n/adminLanguage'

function getInitials(name = '', email = '') {
  const source = (name || email || 'A').trim()
  const parts = source.split(/\s+/).filter(Boolean)
  if (parts.length >= 2) return `${parts[0][0]}${parts[1][0]}`.toUpperCase()
  return source.slice(0, 2).toUpperCase()
}

const ROLE_LABELS = {
  super_admin: 'Administrator',
  publisher: 'Publisher',
  editor: 'Editor',
  translator: 'Translator',
  media_manager: 'Media manager',
  pilgrim_office: 'Pilgrim office',
}

function roleLabel(user) {
  if (user?.is_master_admin) return 'Master Admin'
  const label = ROLE_LABELS[user?.role] || 'Staff'
  return user?.can_publish && !['super_admin', 'publisher'].includes(user?.role) ? `${label} · approving` : label
}

/* A deputy approver works as a publisher while the delegation lasts (same rule as the server). */
const accessRole = (user) => (user?.can_publish && user?.role !== 'super_admin' ? 'publisher' : user?.role)

const ACT_AS_KEY = 'kibeho.actAs'
function switchTo(id) {
  if (id) sessionStorage.setItem(ACT_AS_KEY, String(id))
  else sessionStorage.removeItem(ACT_AS_KEY)
  window.location.assign('/admin')
}

/* The server enforces these rules; this only hides screens a role cannot use. */
const ADMIN_ONLY = ['menus', 'buttons', 'settings', 'form-routing', 'backup', 'users']
const PILGRIM = ['event-registrations', 'accommodation-reservations', 'enquiries']
const MEDIA = ['gallery', 'videos']

function canOpen(user, to) {
  const screen = to.replace(/^\/admin\/?/, '')
  const role = accessRole(user)
  if (role === 'super_admin' || !screen) return true
  if (ADMIN_ONLY.includes(screen)) return false
  if (screen === 'statistics') return role !== 'translator'
  if (role === 'pilgrim_office') return PILGRIM.includes(screen)
  if (role === 'media_manager') return MEDIA.includes(screen)
  if (PILGRIM.includes(screen)) return role === 'publisher'
  if (screen === 'translations') return role === 'publisher'
  if (screen === 'gallery') return role !== 'translator'
  return true
}

export default function AdminLayout() {
  const { user, logout } = useAuth()
  const { company } = useContent()
  const [adminLanguage, setAdminLanguage] = useAdminLanguage()
  useAdminTranslation(adminLanguage)
  const navigate = useNavigate()
  const [menuOpen, setMenuOpen] = useState(false)
  const menuRef = useRef(null)
  const { pathname } = useLocation()
  const [reviewCount, setReviewCount] = useState(0)
  const [ownWaiting, setOwnWaiting] = useState(0)
  const reviews = ['super_admin', 'publisher', 'editor', 'translator'].includes(accessRole(user))
  const acting = Boolean(user?.acting_admin_name)
  const [staff, setStaff] = useState([])

  // The server ignored the request to act as someone (for example, their account was removed).
  useEffect(() => {
    if (user && !acting && sessionStorage.getItem(ACT_AS_KEY)) sessionStorage.removeItem(ACT_AS_KEY)
  }, [user, acting])

  useEffect(() => {
    if (user?.role !== 'super_admin' || acting) return
    api('/api/users')
      .then((rows) => setStaff(rows.filter((row) => row.role !== 'super_admin' && row.role !== 'client')))
      .catch(() => {})
  }, [user?.role, acting])

  useEffect(() => {
    if (!reviews) return undefined
    const load = () =>
      api('/api/content-changes/count')
        .then((data) => {
          setReviewCount(data.count || 0)
          setOwnWaiting(data.waiting || 0)
        })
        .catch(() => {})
    load()
    window.addEventListener('cms:review-changed', load)
    window.addEventListener('focus', load)
    return () => {
      window.removeEventListener('cms:review-changed', load)
      window.removeEventListener('focus', load)
    }
  }, [reviews, pathname])
  const waitingCount = user?.can_publish ? reviewCount : ownWaiting
  const waitingText = user?.can_publish
    ? `Waiting for your approval: ${waitingCount}. Visitors cannot see these changes yet.`
    : `Your changes not public yet: ${waitingCount}. Only you see them on the site until a publisher approves them.`
  const logoSrc = company?.logo || '/images/logo/logo-transparent.png'

  const links = [
    { to: '/admin', label: 'Dashboard', end: true },
    { to: '/admin/statistics', label: 'Statistics' },
    { to: '/admin/review', label: `${user?.can_publish ? 'Review & publish' : 'My changes'}${reviewCount ? ` (${reviewCount})` : ''}` },
    { to: '/admin/translation-status', label: 'Translation status' },
    { to: '/admin/menus', label: 'Site menus' },
    { to: '/admin/buttons', label: 'Site buttons' },
    { to: '/admin/sections', label: 'Site pages' },
    { to: '/admin/home-hero', label: 'Home hero' },
    { to: '/admin/translations', label: 'Translations' },
    { to: '/admin/announcements', label: 'Announcements' },
    { to: '/admin/blog', label: 'Articles / News' },
    { to: '/admin/upcoming-pilgrimages', label: 'Annual celebrations' },
    { to: '/admin/event-registrations', label: 'Event registrations' },
    { to: '/admin/services', label: 'Pilgrimage services' },
    { to: '/admin/shrine-projects', label: 'Development projects' },
    { to: '/admin/apparition-sites', label: 'Apparition sites' },
    { to: '/admin/main-places', label: 'Main places' },
    { to: '/admin/visionaries', label: 'Visionaries' },
    { to: '/admin/mary-messages', label: 'Messages of Mary' },
    { to: '/admin/travel-routes', label: 'Travel routes' },
    { to: '/admin/official-prayers', label: 'Official prayers' },
    { to: '/admin/spiritual-books', label: 'Spiritual books' },
    { to: '/admin/audio-items', label: 'Audio & broadcast' },
    { to: '/admin/communities', label: 'Communities' },
    { to: '/admin/mass-schedules', label: 'Mass schedules' },
    { to: '/admin/projects', label: 'Accommodations' },
    { to: '/admin/accommodation-reservations', label: 'Reservations' },
    { to: '/admin/pastoral-team', label: 'Pastoral team' },
    { to: '/admin/gallery', label: 'Media gallery' },
    { to: '/admin/videos', label: 'Videos (YouTube)' },
    { to: '/admin/enquiries', label: 'Enquiries' },
    { to: '/admin/form-routing', label: 'Form recipients' },
    { to: '/admin/audit', label: 'CMS audit' },
    { to: '/admin/settings', label: 'Settings' },
    { to: '/admin/backup', label: 'Backup & restore' },
    { to: '/admin/users', label: 'Users' },
  ].filter((link) => canOpen(user, link.to))

  useEffect(() => {
    if (!menuOpen) return undefined
    const onPointerDown = (event) => {
      if (!menuRef.current?.contains(event.target)) setMenuOpen(false)
    }
    const onKey = (event) => {
      if (event.key === 'Escape') setMenuOpen(false)
    }
    document.addEventListener('mousedown', onPointerDown)
    document.addEventListener('keydown', onKey)
    return () => {
      document.removeEventListener('mousedown', onPointerDown)
      document.removeEventListener('keydown', onKey)
    }
  }, [menuOpen])

  const handleLogout = async () => {
    setMenuOpen(false)
    if (acting) return switchTo(null)
    await logout()
    navigate('/admin/login')
  }

  return (
    <div className={styles.shell}>
      <aside className={styles.sidebar}>
        <NavLink to="/admin" className={styles.brand}>
          <img
            src={logoSrc}
            alt={company?.name || 'Shrine of Our Lady of Kibeho'}
            className={styles.brandLogo}
          />
          <span className={styles.brandText}>
            <span className={styles.brandName}>{company?.name || 'Shrine of Our Lady of Kibeho'}</span>
            <span className={styles.brandRole}>{roleLabel(user)}</span>
          </span>
        </NavLink>

        <nav className={styles.nav} aria-label="Admin">
          {links.map((link) => (
            <NavLink
              key={link.to}
              to={link.to}
              end={link.end}
              className={({ isActive }) => (isActive ? 'active' : undefined)}
            >
              {link.label}
            </NavLink>
          ))}
        </nav>
      </aside>

      <div className={styles.content}>
        <header className={styles.appHeader}>
          <div className={styles.appHeaderLeft}>
            <p className={styles.appHeaderEyebrow}>Admin dashboard</p>
            <p className={styles.appHeaderHint}>Manage site content and settings</p>
          </div>

          <div className={styles.appHeaderRight}>
            {staff.length ? (
              <select aria-label="View the dashboard as" className={styles.viewSiteLink} style={{ width: "auto", flex: "none" }} value=""
                onChange={(e) => e.target.value && switchTo(e.target.value)}>
                <option value="">View as…</option>
                {staff.map((row) => <option key={row.id} value={row.id}>{row.name} · {ROLE_LABELS[row.role] || row.role}</option>)}
              </select>
            ) : null}
            <AdminLanguageSwitch value={adminLanguage} onChange={setAdminLanguage} className={styles.viewSiteLink} />
            <a
              href="/docs/sitemap-and-admin-guide"
              className={styles.viewSiteLink}
              target="_blank"
              rel="noreferrer"
            >
              <BookOpen size={14} aria-hidden="true" />
              User guide
              <ExternalLink size={14} aria-hidden="true" />
            </a>
            <Link to="/" className={styles.viewSiteLink} target="_blank" rel="noreferrer">
              View site
              <ExternalLink size={14} aria-hidden="true" />
            </Link>

            <div className={styles.profileWrap} ref={menuRef}>
              <button
                type="button"
                className={styles.profileCard}
                onClick={() => setMenuOpen((open) => !open)}
                aria-haspopup="menu"
                aria-expanded={menuOpen}
              >
                <span className={styles.avatar} aria-hidden="true">
                  {getInitials(user?.name, user?.email)}
                </span>
                <span className={styles.profileMeta}>
                  <span className={styles.profileName}>{user?.name || 'Admin'}</span>
                  <span className={styles.profileEmail}>{user?.email}</span>
                </span>
                <ChevronDown
                  size={16}
                  className={`${styles.profileChevron} ${menuOpen ? styles.profileChevronOpen : ''}`}
                  aria-hidden="true"
                />
              </button>

              {menuOpen && (
                <div className={styles.profileMenu} role="menu">
                  <div className={styles.profileMenuHeader}>
                    <p className={styles.profileMenuName}>{user?.name || 'Admin'}</p>
                    <p className={styles.profileMenuRole}>{roleLabel(user)}</p>
                  </div>
                  <NavLink
                    to="/admin/account"
                    role="menuitem"
                    className={styles.profileMenuItem}
                    onClick={() => setMenuOpen(false)}
                  >
                    <UserRound size={16} aria-hidden="true" />
                    My account
                  </NavLink>
                  <button
                    type="button"
                    role="menuitem"
                    className={`${styles.profileMenuItem} ${styles.profileMenuDanger}`}
                    onClick={handleLogout}
                  >
                    <LogOut size={16} aria-hidden="true" />
                    {acting ? 'Back to my account' : 'Log out'}
                  </button>
                </div>
              )}
            </div>
          </div>
        </header>

        <main className={styles.main}>
          {acting ? (
            <div className={styles.card} role="status" style={{ marginBottom: '1rem', borderLeft: '4px solid #b7791f' }}>
              <strong>You are working as {user.name} ({roleLabel(user)}).</strong>{' '}
              You see and can do only what they can. Changes are recorded as “{user.name} (by {user.acting_admin_name})”.{' '}
              <button type="button" className={styles.btn} onClick={() => switchTo(null)}>Back to my account</button>
            </div>
          ) : null}
          {reviews && waitingCount > 0 && pathname !== '/admin/review' ? (
            <div className={styles.card} role="status" style={{ marginBottom: '1rem', borderLeft: '4px solid #b7791f' }}>
              <p style={{ margin: '0 0 0.75rem' }}><strong>{waitingText}</strong></p>
              <Link to="/admin/review" className={styles.btn}>{user?.can_publish ? 'Review & publish' : 'My changes'}</Link>
            </div>
          ) : null}
          <Outlet />
        </main>

        <footer className={styles.appFooter}>
          <p>
            Developed by{' '}
            <a href="https://iremetech.com" target="_blank" rel="noreferrer">
              Ireme Tech
            </a>
          </p>
        </footer>
      </div>
    </div>
  )
}
