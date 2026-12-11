import LocalizedLink from '@components/LocalizedLink'
import { useLocale } from '@context/LocaleContext'

const TEXT = {
  en: ['We use these details only to handle your request.', 'Privacy'],
  fr: ['Nous utilisons ces informations uniquement pour traiter votre demande.', 'Confidentialité'],
  de: ['Wir verwenden diese Angaben nur, um Ihre Anfrage zu bearbeiten.', 'Datenschutz'],
}

const hidden = { position: 'absolute', left: '-9999px', width: 1, height: 1, overflow: 'hidden' }

/** Privacy line for public forms, plus a trap field that only bots fill in. */
export default function FormPrivacy() {
  const { locale } = useLocale()
  const [text, link] = TEXT[locale] || TEXT.en
  return (
    <>
      <div style={hidden} aria-hidden="true">
        <label>
          Fax number
          <input type="text" name="fax_number" data-trap tabIndex={-1} autoComplete="off" defaultValue="" />
        </label>
      </div>
      <p style={{ fontSize: '0.85rem', marginTop: '0.75rem' }}>
        {text} <LocalizedLink to="/privacy" style={{ textDecoration: 'underline' }}>{link}</LocalizedLink>
      </p>
    </>
  )
}
