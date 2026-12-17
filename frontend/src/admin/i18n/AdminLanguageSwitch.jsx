import { Languages } from 'lucide-react'
import { ADMIN_LANGUAGES } from './adminLanguage'

/** English / Français for the admin screens only. The website's languages are set under Translations. */
export default function AdminLanguageSwitch({ value, onChange, className, style }) {
  return (
    <label className={className} style={{ display: 'inline-flex', alignItems: 'center', gap: '.35rem', ...style }}>
      <Languages size={14} aria-hidden="true" />
      <select
        aria-label="Admin language"
        data-no-translate
        value={value}
        onChange={(e) => onChange(e.target.value)}
        style={{ border: 0, background: 'transparent', font: 'inherit', color: 'inherit', cursor: 'pointer' }}
      >
        {ADMIN_LANGUAGES.map((lang) => (
          <option key={lang.code} value={lang.code}>{lang.label}</option>
        ))}
      </select>
    </label>
  )
}
