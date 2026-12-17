import lazyWithReload from '@utils/lazyWithReload'
import { Suspense } from 'react'
import { Link, Navigate, useParams } from 'react-router-dom'
import styles from '../DocsLayout.module.css'
import { DocsToolbar, DocsCrossNav } from '../DocsChrome'
import PageLoader from '../../components/ui/PageLoader'
import {
  GUIDE_CHAPTERS,
  GUIDE_BASE,
  SERVER_REQUIREMENTS,
  findGuideChapter,
  guidePath,
} from './guideNav'

const CHAPTER_PAGES = {
  StartHere: lazyWithReload(() => import('./sections/StartHere')),
  Audit: lazyWithReload(() => import('./sections/Audit')),
  SignIn: lazyWithReload(() => import('./sections/SignIn')),
  Settings: lazyWithReload(() => import('./sections/Settings')),
  Offerings: lazyWithReload(() => import('./sections/Offerings')),
  Languages: lazyWithReload(() => import('./sections/Languages')),
  MenusMedia: lazyWithReload(() => import('./sections/MenusMedia')),
  PagesNews: lazyWithReload(() => import('./sections/PagesNews')),
  Directories: lazyWithReload(() => import('./sections/Directories')),
  Translations: lazyWithReload(() => import('./sections/Translations')),
  EnquiriesUsers: lazyWithReload(() => import('./sections/EnquiriesUsers')),
  Backup: lazyWithReload(() => import('./sections/Backup')),
  Sitemap: lazyWithReload(() => import('./sections/Sitemap')),
  ContentTypes: lazyWithReload(() => import('./sections/ContentTypes')),
  Checklist: lazyWithReload(() => import('./sections/Checklist')),
  Future: lazyWithReload(() => import('./sections/Future')),
}

function GuideSidebar({ activeSlug }) {
  return (
    <aside className={styles.toc} aria-label="Guide chapters">
      <h2>Guide chapters</h2>
      {GUIDE_CHAPTERS.map((chapter) => {
        const to = guidePath(chapter.slug)
        const active = (activeSlug || '') === chapter.slug
        return (
          <Link
            key={chapter.slug || 'index'}
            to={to}
            className={active ? styles.tocActive : undefined}
            aria-current={active ? 'page' : undefined}
          >
            {chapter.label}
          </Link>
        )
      })}
      <hr className={styles.tocDivider} />
      <Link to={SERVER_REQUIREMENTS.to} className={styles.tocExternal}>
        {SERVER_REQUIREMENTS.label} ↗
      </Link>
    </aside>
  )
}

export default function AdminGuidePage() {
  const { section } = useParams()
  const found = findGuideChapter(section)

  if (!found) {
    return <Navigate to={GUIDE_BASE} replace />
  }

  const { current, prev, next } = found
  const Page = CHAPTER_PAGES[current.page]
  const stepLabel = `${found.index + 1} of ${GUIDE_CHAPTERS.length}`

  return (
    <div>
      <div className={styles.pageHeader}>
        <p className={styles.brandEyebrow}>Administrator guide · {stepLabel}</p>
        <h1>{current.title}</h1>
        <p className={styles.lede}>
          Short chapters so staff can follow one topic at a time. Use <strong>Back</strong> /{' '}
          <strong>Next</strong> below, or jump from the chapter list. Technical details for Diocese IT and
          the hosting partner: <Link to={SERVER_REQUIREMENTS.to}>{SERVER_REQUIREMENTS.to}</Link>
        </p>
      </div>

      <DocsToolbar
        downloadHref="/evaluation-downloads/sitemap-and-admin-guide.md"
        downloadLabel="Download full guide (.md)"
      />

      <div className={styles.layout}>
        <GuideSidebar activeSlug={current.slug} />
        <article className={styles.article}>
          <Suspense fallback={<PageLoader />}>
            <Page />
          </Suspense>

          <DocsCrossNav
            prev={
              prev
                ? { to: guidePath(prev.slug), label: prev.label }
                : { to: '/docs', label: 'Documentation hub' }
            }
            next={
              next
                ? { to: guidePath(next.slug), label: next.label }
                : { to: SERVER_REQUIREMENTS.to, label: SERVER_REQUIREMENTS.label }
            }
          />
        </article>
      </div>
    </div>
  )
}
