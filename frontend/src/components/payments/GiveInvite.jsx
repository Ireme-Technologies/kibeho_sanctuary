import Link from '@components/LocalizedLink'
import { Church, Flame, Handshake, Heart } from 'lucide-react'
import { useLocale } from '@context/LocaleContext'
import RichText from '@components/ui/RichText'
import { getInvolvedHref, serviceKeyForActionKind } from '@utils/giveServices'
import styles from './GiveInvite.module.css'

const PILLAR_ICONS = [Flame, Heart, Church, Handshake]

function InviteCard({ leadHtml, leadText, pillars, priceLabel, ctaLabel, ctaHref = '#pledge' }) {
  return (
    <section className={styles.wrap}>
      {leadHtml ? (
        <RichText html={leadHtml} className={styles.lead} />
      ) : (
        <p className={styles.lead}>{leadText}</p>
      )}
      {pillars.length ? <ul className={styles.pillars}>
        {pillars.map((label, index) => {
          const Icon = PILLAR_ICONS[index] || Heart
          return (
            <li key={label}>
              <Icon size={18} />
              <span>{label}</span>
            </li>
          )
        })}
      </ul> : null}
      <div className={styles.inviteActions}>
        {priceLabel ? <span className={styles.price}>{priceLabel}</span> : null}
        {ctaHref.startsWith('#') ? (
          <a href={ctaHref} className={styles.begin}>
            {ctaLabel}
          </a>
        ) : (
          <Link to={ctaHref} className={styles.begin}>
            {ctaLabel}
          </Link>
        )}
      </div>
    </section>
  )
}

export default function GiveInvite({ introHtml }) {
  const { t } = useLocale()
  return (
    <InviteCard
      leadHtml={introHtml}
      leadText={t('invite.donation.lead')}
      pillars={[t('invite.donation.p1'), t('invite.donation.p2'), t('invite.donation.p3')]}
      ctaLabel={t('offer.giveNow')}
      ctaHref={getInvolvedHref('offerings')}
    />
  )
}

export function ActionInvite({ kind, priceLabel, introHtml }) {
  const { t } = useLocale()
  if (!['candle', 'mass', 'prayer', 'testimony', 'partnership'].includes(kind)) return null
  const cta =
    kind === 'candle'
      ? t('offer.lightCandle')
      : kind === 'mass'
        ? t('offer.haveMass')
        : kind === 'prayer'
          ? t('private.prayer')
          : kind === 'testimony'
            ? t('private.testimony')
            : t('offer.beginPartnership')
  const isPrivate = kind === 'prayer' || kind === 'testimony'
  const leadKey = `invite.${kind}.lead`
  const privateLead = t(kind === 'prayer' ? 'invite.prayerText' : 'invite.testimonyText')
  const leadText = isPrivate ? privateLead : t(leadKey) !== leadKey ? t(leadKey) : t('invite.candle.lead')
  const pillars = isPrivate ? [] : [1, 2, 3].map((n) => {
    const key = `invite.${kind}.p${n}`
    return t(key) !== key ? t(key) : t(`invite.candle.p${n}`)
  })
  const ctaHref =
    isPrivate
      ? '#pledge'
      : getInvolvedHref(serviceKeyForActionKind(kind))

  return (
    <InviteCard
      leadHtml={introHtml}
      leadText={leadText}
      pillars={pillars}
      priceLabel={priceLabel}
      ctaLabel={cta}
      ctaHref={ctaHref}
    />
  )
}

const INVOLVE = {
  candle: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: '/spirituality/mass-request', title: 'invite.massTitle', text: 'invite.massText' },
      { to: '/spirituality/prayer-intentions', title: 'invite.prayerTitle', text: 'invite.prayerText' },
      { to: getInvolvedHref('offerings'), title: 'invite.giveTitle', text: 'invite.giveText' },
    ],
  },
  mass: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: '/spirituality/light-a-candle', title: 'invite.candleTitle', text: 'invite.candleText' },
      { to: '/spirituality/prayer-intentions', title: 'invite.prayerTitle', text: 'invite.prayerText' },
      { to: getInvolvedHref('offerings'), title: 'invite.giveTitle', text: 'invite.giveText' },
    ],
  },
  prayer: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: '/spirituality/light-a-candle', title: 'invite.candleTitle', text: 'invite.candleText' },
      { to: '/spirituality/mass-request', title: 'invite.massTitle', text: 'invite.massText' },
      { to: '/spirituality/share-testimony', title: 'invite.testimonyTitle', text: 'invite.testimonyText' },
    ],
  },
  testimony: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: '/spirituality/prayer-intentions', title: 'invite.prayerTitle', text: 'invite.prayerText' },
      { to: '/shrine/messages', title: 'invite.messagesTitle', text: 'invite.messagesText' },
      { to: getInvolvedHref('offerings'), title: 'invite.giveTitle', text: 'invite.giveText' },
    ],
  },
  partnership: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: getInvolvedHref('offerings'), title: 'invite.giveTitle', text: 'invite.giveText' },
      { to: '/spirituality/prayer-intentions', title: 'invite.prayerTitle', text: 'invite.prayerText' },
      { to: '/support/projects', title: 'invite.projectTitle', text: 'invite.projectText' },
    ],
  },
  donation: {
    title: 'invite.involveTitle',
    lead: 'invite.involveLead',
    links: [
      { to: '/support/projects', title: 'invite.projectTitle', text: 'invite.projectText' },
      { to: '/spirituality/light-a-candle', title: 'invite.candleTitle', text: 'invite.candleText' },
      { to: '/spirituality/mass-request', title: 'invite.massTitle', text: 'invite.massText' },
    ],
  },
  story: {
    title: 'story.joinTitle',
    lead: 'story.joinLead',
    links: [
      { to: '/pilgrimage/annual-celebrations', title: 'story.calendarTitle', text: '' },
      { to: '/pilgrimage/plan', title: 'story.planTitle', text: '' },
      { to: '/support/get-involved', title: 'story.involvedTitle', text: '' },
    ],
  },
}

export function InvolveMore({ variant = 'donation', title, lead, links }) {
  const { t } = useLocale()
  const data = INVOLVE[variant] || INVOLVE.donation
  const heading = title || t(data.title)
  const intro = lead || t(data.lead)
  const cards =
    Array.isArray(links) && links.length
      ? links.map((item) => ({
          to: item.path || item.to,
          title: item.label || t(item.title),
          text: item.label ? item.text || '' : item.text ? t(item.text) : '',
        }))
      : data.links.map((item) => ({
          to: item.to,
          title: t(item.title),
          text: item.text ? t(item.text) : '',
        }))
  const asButtons = variant === 'story' || cards.every((item) => !String(item.text || '').trim())

  return (
    <section className={styles.involve} id="join" aria-labelledby="involve-heading">
      <h2 id="involve-heading">{heading}</h2>
      {intro ? <p className={styles.involveLead}>{intro}</p> : null}
      <nav className={asButtons ? styles.involveActions : styles.involveGrid} aria-label={heading}>
        {cards.map((item) =>
          asButtons ? (
            <Link key={item.to} to={item.to} className={styles.involveBtn}>
              {item.title}
            </Link>
          ) : (
            <Link key={item.to} to={item.to} className={styles.involveCard}>
              <strong>{item.title}</strong>
              <span>{item.text}</span>
            </Link>
          ),
        )}
      </nav>
    </section>
  )
}

export function isStalePaymentCopy(value) {
  return /bank of kigali|banque populaire|momo pay|accounts of the diocese|mobile money|00266|475453/i.test(
    String(value || '')
  )
}

export function isStaleInviteCopy(html, kind) {
  const text = String(html || '')
  if (!text.trim()) return true
  if (kind === 'candle') return /popular piety|piety of the people/i.test(text)
  if (kind === 'mass') return /offering for a Mass is USD/i.test(text)
  return false
}
