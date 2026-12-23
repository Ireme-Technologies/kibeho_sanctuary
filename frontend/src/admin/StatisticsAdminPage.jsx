import { useEffect, useMemo, useState } from 'react'
import { fetchStatistics } from '@api/cms'
import FlashMessage from './components/FlashMessage'
import styles from './admin.module.css'
import s from './StatisticsAdminPage.module.css'

const PERIODS = [
  { days: 7, label: 'Last 7 days' },
  { days: 30, label: 'Last 30 days' },
  { days: 90, label: 'Last 3 months' },
  { days: 365, label: 'Last 12 months' },
]

const SOURCE_LABELS = {
  whatsapp: 'WhatsApp',
  facebook: 'Facebook',
  instagram: 'Instagram',
  x: 'X (Twitter)',
  telegram: 'Telegram',
  email: 'E-mail',
  shared: 'Shared link (other apps)',
  search: 'Search engines',
  link: 'Other websites',
  direct: 'Typed or bookmarked',
  native: 'Phone share menu',
  copy: 'Copied link',
  mobile: 'Phone',
  tablet: 'Tablet',
  desktop: 'Computer',
}

const number = (n) => Number(n || 0).toLocaleString()
const label = (key) => SOURCE_LABELS[key] || String(key).toUpperCase()

function shortDate(iso) {
  return new Date(`${iso}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

/** Views per day: one line, with the day's views, shares and downloads on hover. */
function TrendChart({ daily }) {
  const [hover, setHover] = useState(null)
  const W = 720
  const H = 220
  const pad = { l: 40, r: 12, t: 12, b: 28 }
  const max = Math.max(4, ...daily.map((d) => d.view))
  const step = Math.ceil(max / 4)
  const top = step * 4
  const x = (i) => pad.l + (daily.length > 1 ? (i * (W - pad.l - pad.r)) / (daily.length - 1) : (W - pad.l - pad.r) / 2)
  const y = (v) => pad.t + (1 - v / top) * (H - pad.t - pad.b)
  const line = daily.map((d, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(d.view).toFixed(1)}`).join(' ')
  const ticks = [0, 1, 2, 3, 4].map((k) => k * step)
  const every = Math.max(1, Math.ceil(daily.length / 7))
  const current = hover === null ? null : daily[hover]

  const onMove = (event) => {
    const box = event.currentTarget.getBoundingClientRect()
    const px = ((event.clientX - box.left) / box.width) * W
    const i = Math.round(((px - pad.l) / (W - pad.l - pad.r)) * (daily.length - 1))
    setHover(Math.min(daily.length - 1, Math.max(0, i)))
  }

  return (
    <div className={s.chartWrap}>
      <svg
        viewBox={`0 0 ${W} ${H}`}
        className={s.chart}
        role="img"
        aria-label="Views per day"
        onMouseMove={onMove}
        onMouseLeave={() => setHover(null)}
      >
        {ticks.map((t) => (
          <g key={t}>
            <line x1={pad.l} x2={W - pad.r} y1={y(t)} y2={y(t)} className={s.grid} />
            <text x={pad.l - 8} y={y(t) + 4} textAnchor="end" className={s.axis}>{number(t)}</text>
          </g>
        ))}
        {daily.map((d, i) =>
          i % every === 0 || i === daily.length - 1 ? (
            <text key={d.date} x={x(i)} y={H - 8} textAnchor="middle" className={s.axis}>{shortDate(d.date)}</text>
          ) : null,
        )}
        <path d={line} className={s.line} />
        {current ? (
          <g>
            <line x1={x(hover)} x2={x(hover)} y1={pad.t} y2={H - pad.b} className={s.crosshair} />
            <circle cx={x(hover)} cy={y(current.view)} r="5" className={s.dot} />
          </g>
        ) : null}
        <rect x={pad.l} y={pad.t} width={W - pad.l - pad.r} height={H - pad.t - pad.b} fill="transparent" />
      </svg>
      {current ? (
        <div className={s.tooltip} style={{ left: `${(x(hover) / W) * 100}%` }}>
          <strong>{shortDate(current.date)}</strong>
          <span>{number(current.view)} views</span>
          <span>{number(current.share)} shares</span>
          <span>{number(current.download)} downloads</span>
        </div>
      ) : null}
    </div>
  )
}

function BarList({ title, data, note }) {
  const rows = Object.entries(data || {})
  const max = Math.max(1, ...rows.map(([, n]) => n))
  const total = rows.reduce((sum, [, n]) => sum + n, 0)
  return (
    <section className={s.panel}>
      <h2 className={s.panelTitle}>{title}</h2>
      {note ? <p className={styles.muted}>{note}</p> : null}
      {rows.length ? (
        <ul className={s.bars}>
          {rows.map(([key, n]) => (
            <li key={key} title={`${label(key)}: ${number(n)}`}>
              <span className={s.barLabel}>{label(key)}</span>
              <span className={s.barTrack}>
                <span className={s.barFill} style={{ width: `${(n / max) * 100}%` }} />
              </span>
              <span className={s.barValue}>
                {number(n)} <small>{Math.round((n / total) * 100)}%</small>
              </span>
            </li>
          ))}
        </ul>
      ) : (
        <p className={styles.muted}>Nothing yet for this period.</p>
      )}
    </section>
  )
}

export default function StatisticsAdminPage() {
  const [days, setDays] = useState(30)
  const [type, setType] = useState('')
  const [data, setData] = useState(null)
  const [error, setError] = useState('')

  useEffect(() => {
    let live = true
    setError('')
    fetchStatistics({ days, type })
      .then((result) => live && setData(result))
      .catch((err) => live && setError(err.message || 'Could not load the statistics.'))
    return () => {
      live = false
    }
  }, [days, type])

  const totals = data?.totals || {}
  const fromShares = useMemo(
    () => Object.entries(data?.sources || {}).filter(([k]) => !['direct', 'search', 'link'].includes(k)).reduce((n, [, v]) => n + v, 0),
    [data],
  )

  return (
    <div>
      <div className={styles.topbar}>
        <h1>Statistics</h1>
      </div>
      <FlashMessage type="error" message={error} onClear={() => setError('')} />
      <p className={styles.langLegend}>
        How many people open, share and download what the site publishes. No names or addresses are kept: a person
        is counted once a day per item, and staff who are signed in are not counted.
      </p>

      <div className={s.filters}>
        <label>
          Period{' '}
          <select value={days} onChange={(e) => setDays(Number(e.target.value))}>
            {PERIODS.map((p) => <option key={p.days} value={p.days}>{p.label}</option>)}
          </select>
        </label>
        <label>
          Content{' '}
          <select value={type} onChange={(e) => setType(e.target.value)}>
            <option value="">Everything</option>
            {Object.entries(data?.types || {}).map(([key, name]) => <option key={key} value={key}>{name}</option>)}
          </select>
        </label>
      </div>

      {!data ? (
        <p className={styles.muted}>Loading…</p>
      ) : (
        <>
          <div className={styles.statGrid}>
            {[
              ['Views', totals.view, 'Pages opened'],
              ['Visitors', totals.visitors, 'Counted once a day'],
              ['From shared links', fromShares, `${number(data.sources?.whatsapp)} from WhatsApp`],
              ['Shares', totals.share, `${number(data.shareChannels?.whatsapp)} on WhatsApp`],
              ['Downloads', totals.download, 'PDFs and posters'],
              ['Plays', totals.play, 'Videos and audio'],
            ].map(([name, value, sub]) => (
              <div key={name} className={styles.statCard}>
                <p className={styles.statLabel}>{name}</p>
                <p className={styles.statValue}>{number(value)}</p>
                <p className={styles.statSub}>{sub}</p>
              </div>
            ))}
          </div>

          <section className={s.panel}>
            <h2 className={s.panelTitle}>Views per day</h2>
            <TrendChart daily={data.daily || []} />
          </section>

          <div className={s.panels}>
            <BarList title="Where visitors came from" data={data.sources} />
            <BarList title="How people shared" data={data.shareChannels} note="Taps on the share buttons. Opens of those links are in “Where visitors came from”." />
            <BarList title="Device" data={data.devices} />
            <BarList title="Language" data={data.languages} />
          </div>

          <section className={s.panel}>
            <h2 className={s.panelTitle}>By item</h2>
            <div className={s.tableScroll}>
              <table className={styles.table}>
                <thead>
                  <tr>
                    <th>Item</th>
                    <th>Kind</th>
                    <th className={s.num}>Views</th>
                    <th className={s.num}>From WhatsApp</th>
                    <th className={s.num}>From all shares</th>
                    <th className={s.num}>Shares</th>
                    <th className={s.num}>WhatsApp shares</th>
                    <th className={s.num}>Downloads</th>
                    <th className={s.num}>Plays</th>
                  </tr>
                </thead>
                <tbody>
                  {(data.items || []).map((row) => (
                    <tr key={`${row.type}-${row.id}`}>
                      <td>{row.path ? <a href={row.path} target="_blank" rel="noopener noreferrer">{row.title}</a> : row.title}</td>
                      <td>{row.typeLabel}</td>
                      <td className={s.num}>{number(row.views)}</td>
                      <td className={s.num}>{number(row.fromWhatsapp)}</td>
                      <td className={s.num}>{number(row.fromShares)}</td>
                      <td className={s.num}>{number(row.shares)}</td>
                      <td className={s.num}>{number(row.whatsappShares)}</td>
                      <td className={s.num}>{number(row.downloads)}</td>
                      <td className={s.num}>{number(row.plays)}</td>
                    </tr>
                  ))}
                  {!data.items?.length ? (
                    <tr>
                      <td colSpan={9}>Nothing has been viewed, shared or downloaded in this period yet.</td>
                    </tr>
                  ) : null}
                </tbody>
              </table>
            </div>
          </section>
        </>
      )}
    </div>
  )
}
