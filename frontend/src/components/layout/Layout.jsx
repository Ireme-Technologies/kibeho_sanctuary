import { useEffect, useLayoutEffect, useRef } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import { useContent } from '@context/ContentContext'
import { useLocale } from '@context/LocaleContext'
import { getPageFallback } from '@data/pages/content'
import { mergePageContent } from '@data/pages/mergePageContent'
import { sectionKeyForPath } from '@data/pages/registry'
import { cmsKeyForPath, parseLocalizedPathname, stripLocale, remapPathForLocale } from '@i18n/localizedPath'
import { applyLanguageAlternates, applyPageSeo, DEFAULT_SEO, stripHtml } from '@utils/seo'
import { bindScrollRise } from '@utils/scrollRise'
import { visitSource } from '@utils/track'
import Navbar from './Navbar'
import Footer from './Footer'
import PreviewNotice from './PreviewNotice'
import OtherCelebrations from './OtherCelebrations'
import styles from './Layout.module.css'

const PUBLIC_SEO = {
  '/news': {
    title: 'News',
    description: 'News, events, Rector and Bishop messages, and press from the Shrine of Our Lady of Kibeho.',
  },
  '/announcements': {
    title: 'Announcements',
    description: 'Official notices and programmes from the Shrine of Our Lady of Kibeho.',
  },
  '/gallery': {
    title: 'Photos',
    description: 'Photo gallery of the Shrine of Our Lady of Kibeho.',
  },
  '/contact': {
    title: 'Contact',
    description: 'Contact the Pilgrimage Office of the Shrine of Our Lady of Kibeho.',
  },
  '/support/projects': {
    title: 'Current projects',
    description: 'Development projects of the Shrine of Our Lady of Kibeho — need, solution, and how to take part.',
  },
}

/**
 * hasHero: passed down from the router (see src/router/index.jsx).
 * true only for the routes rendered inside the "/" Layout branch (Home),
 * so the navbar knows whether it should start transparent.
 */
export default function Layout({ hasHero = false }) {
  const { pathname } = useLocation()
  const pageRef = useRef(null)
  const { company, section, pages } = useContent()
  const { t, locale, locales, defaultLocale } = useLocale()
  const pathOnly = stripLocale(pathname)
  const isEventPage = /^\/pilgrimages\/[^/]+$/.test(pathOnly)

  // Note where the visitor came from (a WhatsApp link, Facebook, search) before they move on.
  useEffect(() => {
    visitSource()
  }, [])

  useEffect(() => {
    window.scrollTo({ top: 0, left: 0, behavior: 'instant' })
  }, [pathname])

  useLayoutEffect(() => bindScrollRise(pageRef.current), [pathname])

  useEffect(() => {
    applyLanguageAlternates(
      (locales || []).map(({ code }) => ({ lang: code, path: remapPathForLocale(pathname, code, pages, defaultLocale) })),
      remapPathForLocale(pathname, defaultLocale, pages, defaultLocale),
    )
  }, [pathname, locales, pages, defaultLocale])

  useEffect(() => {
    if (pathOnly === '/') {
      applyPageSeo({
        title: DEFAULT_SEO.title,
        description: DEFAULT_SEO.description,
        path: pathname,
      })
      return
    }
    const key =
      cmsKeyForPath(pathOnly, locale, pages, defaultLocale) || sectionKeyForPath(pathOnly)
    if (!key) {
      const extra = PUBLIC_SEO[pathOnly]
      applyPageSeo({
        title: extra?.title || company?.name || t('brand.name'),
        description: extra?.description || DEFAULT_SEO.description,
        path: pathname,
      })
      return
    }
    const data = mergePageContent(getPageFallback(key) || {}, section(key, {}))
    applyPageSeo({
      title: data.title || company?.name || t('brand.name'),
      description: data.seoDescription || stripHtml(data.intro) || data.subtitle,
      image: data.heroImage,
      path: pathname,
    })
  }, [pathname, pathOnly, company?.name, section, t, locale, pages, defaultLocale])

  return (
    <div className={`site-public ${styles.page}`} ref={pageRef}>
      <Navbar hasHero={hasHero} />
      <main className={`${styles.main} ${!hasHero ? styles.withOffset : ''}`}>
        <Outlet />
      </main>
      {isEventPage ? <OtherCelebrations /> : null}
      <Footer />
      <PreviewNotice />
    </div>
  )
}
