import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { useContent } from '@context/ContentContext'
import { useLocale } from '@context/LocaleContext'
import { fetchPastoralTeam } from '@api/cms'
import { catalogErrorMessage } from '@api/client'
import RichText from '@components/ui/RichText'
import { cardExcerpt } from '@utils/text'
import { resolveSectionContent } from '@data/pages/mergePageContent'
import { heroBackgroundStyle } from '@utils/heroBackground'
import TeamPhoto from '@components/shrine/TeamPhoto'
import styles from './CatalogPage.module.css'

export default function PastoralTeamPage() {
  const { section, resolveHeaderImage, defaultHeaderImage } = useContent()
  const { locale } = useLocale()
  const hero = resolveSectionContent(section, 'shrine.pastoral-team', ['our-lady.pastoral-team'])
  const [items, setItems] = useState([])
  const [error, setError] = useState('')

  useEffect(() => {
    fetchPastoralTeam({ locale })
      .then(setItems)
      .catch((err) => setError(catalogErrorMessage(err)))
  }, [locale])

  const heroImage = resolveHeaderImage(hero.heroImage, '/images/sanctuary/welcome.jpg')

  return (
    <div className={styles.page}>
      <header className={styles.hero} style={heroBackgroundStyle(heroImage)}>
        <div className="container">
          <h1>{hero.title || 'Pastoral Team'}</h1>
        </div>
      </header>

      <div className={`container ${styles.body}`}>
        {hero.intro ? <RichText html={hero.intro} className={styles.intro} /> : null}
        {error ? <p className={styles.empty}>{error}</p> : null}
        {!error && !items.length ? (
          <p className={styles.empty}>Team members will appear here once published.</p>
        ) : null}

        <div className={`${styles.grid} ${styles.teamGrid}`}>
          {items.map((item) => (
            <Link key={item.id} to={item.path || `/shrine/pastoral-team/${item.slug}`} className={`${styles.card} ${styles.teamCard}`}>
              <TeamPhoto src={item.photo || item.coverImage || defaultHeaderImage} />
              <div className={styles.cardBody}>
                {item.role ? <p className={styles.meta}>{item.role}</p> : null}
                <h2>{item.name}</h2>
                {cardExcerpt({ description: item.bio || item.description }) ? (
                  <p className={styles.excerpt}>{cardExcerpt({ description: item.bio || item.description })}</p>
                ) : null}
                <span className={styles.cta}>View profile →</span>
              </div>
            </Link>
          ))}
        </div>
      </div>
    </div>
  )
}
