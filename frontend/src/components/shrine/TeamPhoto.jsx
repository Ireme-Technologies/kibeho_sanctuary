import styles from './TeamPhoto.module.css'

/** Same-size portrait frame that always shows the whole photo (no cropping). */
export default function TeamPhoto({ src, className = '' }) {
  if (!src) return <div className={`${styles.frame} ${className}`} aria-hidden="true" />
  return (
    <div className={`${styles.frame} ${className}`}>
      <img className={styles.backdrop} src={src} alt="" aria-hidden="true" loading="lazy" />
      <img className={styles.photo} src={src} alt="" loading="lazy" />
    </div>
  )
}
