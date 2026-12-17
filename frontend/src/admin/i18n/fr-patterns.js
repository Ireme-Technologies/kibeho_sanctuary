/**
 * Messages built from one pattern and a noun ("Delete this book?", "Failed to load users").
 * Add a noun here when a new kind of item is added to the admin.
 * [French noun, gender]
 */
const NOUNS = {
  accommodation: ['hébergement', 'm'], activity: ['activité', 'f'], 'apparition site': ['lieu d’apparition', 'm'],
  'audio item': ['élément audio', 'm'], book: ['livre', 'm'], community: ['communauté', 'f'],
  'development project': ['projet de développement', 'm'], enquiry: ['demande', 'f'], event: ['événement', 'm'],
  file: ['fichier', 'm'], 'file permanently': ['fichier définitivement', 'm'], item: ['élément', 'm'],
  'mass schedule': ['horaire de messe', 'm'], 'mass schedule entry': ['horaire de messe', 'm'],
  message: ['message', 'm'], post: ['article', 'm'], prayer: ['prière', 'f'], route: ['itinéraire', 'm'],
  service: ['service', 'm'], 'team member': ['membre de l’équipe', 'm'], testimonial: ['témoignage', 'm'],
  user: ['utilisateur', 'm'], video: ['vidéo', 'f'], visionary: ['voyante', 'f'], 'main place': ['lieu principal', 'm'],
  'sacred place': ['lieu saint', 'm'], 'pilgrimage event': ['événement de pèlerinage', 'm'],
  'pilgrimage service': ['service de pèlerinage', 'm'], image: ['image', 'f'], media: ['média', 'm'],
  'lodging item': ['élément d’hébergement', 'm'], 'menu item': ['élément de menu', 'm'],
  'content block': ['bloc de contenu', 'm'], 'hero slide': ['diapositive du bandeau', 'f'], entry: ['entrée', 'f'],
  row: ['ligne', 'f'], 'schedule row': ['ligne d’horaire', 'f'], link: ['lien', 'm'], button: ['bouton', 'm'],
  guideline: ['consigne', 'f'], value: ['valeur', 'f'], account: ['compte', 'm'], 'social link': ['lien social', 'm'],
  'custom icon': ['icône personnalisée', 'f'], 'hours row': ['ligne d’horaires', 'f'], 'quick link': ['lien rapide', 'm'],
  'menu': ['menu', 'm'], 'way to give': ['façon de donner', 'f'], 'top header link': ['lien de l’en-tête', 'm'],
  'Explore link': ['lien Explorer', 'm'], 'photo details': ['détails de la photo', 'm'], 'home hero': ['bandeau d’accueil', 'm'],
  updates: ['mises à jour', 'f'], translations: ['traductions', 'f'], 'default footer image': ['image de pied de page par défaut', 'f'],
  'default header image': ['image d’en-tête par défaut', 'f'], 'this row': ['cette ligne', 'f'], status: ['statut', 'm'],
  languages: ['langues', 'f'], 'gallery visibility': ['visibilité dans la galerie', 'f'], gallery: ['galerie', 'f'],
}

const PLURALS = {
  accommodations: 'hébergements', activities: 'activités', 'audio items': 'éléments audio', books: 'livres',
  communities: 'communautés', 'development projects': 'projets de développement', 'mass schedules': 'horaires des messes',
  messages: 'messages', 'pastoral team': 'équipe pastorale', pilgrimages: 'pèlerinages', posts: 'articles',
  prayers: 'prières', routes: 'itinéraires', 'sacred places': 'lieux saints', services: 'services',
  testimonials: 'témoignages', translations: 'traductions', users: 'utilisateurs', videos: 'vidéos',
  visionaries: 'voyantes', buttons: 'boutons', dashboard: 'tableau de bord', 'home hero': 'bandeau d’accueil',
  media: 'médias', 'media library': 'médiathèque', menus: 'menus', pages: 'pages', settings: 'réglages',
  registrations: 'inscriptions', reservations: 'réservations', event: 'événement', 'backup status': 'état des sauvegardes',
  'site images': 'images du site', 'images to the gallery': 'ajout d’images à la galerie',
}

const vowel = (word) => /^[aeiouyhéèêàâîô]/i.test(word)
const noun = (en) => NOUNS[en] || NOUNS[en.toLowerCase()]
const cap = (text) => text.charAt(0).toUpperCase() + text.slice(1)
const thisOf = ([fr, g]) => (g === 'f' ? `cette ${fr}` : `${vowel(fr) ? 'cet' : 'ce'} ${fr}`)
const theOf = ([fr, g]) => (vowel(fr) ? `l’${fr}` : `${g === 'f' ? 'la' : 'le'} ${fr}`)
const aOf = ([fr, g]) => `${g === 'f' ? 'une' : 'un'} ${fr}`

const DONE = { created: ['créé', 'créée'], added: ['ajouté', 'ajoutée'], updated: ['mis à jour', 'mise à jour'], uploaded: ['téléversé', 'téléversée'] }
const FAILED = {
  load: 'Échec du chargement', save: 'Échec de l’enregistrement', delete: 'Échec de la suppression',
  update: 'Échec de la mise à jour', remove: 'Échec du retrait', add: 'Échec de l’ajout', reorder: 'Échec du réordonnancement',
}

export default [
  [/^Delete this (.+)\?$/, (m) => (noun(m[1]) ? `Supprimer ${thisOf(noun(m[1]))} ?` : null)],
  [/^Remove this (.+)\?$/, (m) => (noun(m[1]) ? `Retirer ${thisOf(noun(m[1]))} ?` : null)],
  [/^Edit (.+)$/, (m, t) => (noun(m[1]) ? `Modifier ${theOf(noun(m[1]))}` : `Modifier ${t(m[1])}`)],
  [/^Add (?:a |an |another )?(.+)$/, (m) => (noun(m[1]) ? `Ajouter ${aOf(noun(m[1]))}` : null)],
  [/^Save (.+)$/, (m) => (noun(m[1]) ? `Enregistrer ${theOf(noun(m[1]))}` : null)],
  [/^(.+?) (created|added|updated|uploaded)(?: successfully)?\.$/, (m) => {
    const n = noun(m[1])
    return n ? `${cap(n[0])} ${DONE[m[2]][n[1] === 'f' ? 1 : 0]}.` : null
  }],
  [/^Failed to (load|save|delete|update|remove|add|reorder)(?: (?:the |this )?(.+?))?\.?$/, (m) => {
    if (!m[2]) return `${FAILED[m[1]]}.`
    const fr = PLURALS[m[2]] || noun(m[2])?.[0]
    return fr ? `${FAILED[m[1]]} : ${fr}.` : null
  }],
]
