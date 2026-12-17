import { useEffect, useState } from 'react'
import fr from './fr'

/**
 * The admin's own language (labels, menus, buttons, messages). Separate from
 * the website's languages: staff choose English or French for themselves, and
 * site content keeps its own language tabs.
 *
 * Screens are written in English. When French is chosen, the text the admin
 * shows is swapped for its French entry in ./fr.js as it appears on screen,
 * so every screen follows without changes. Text people type (page content,
 * names, messages) is never touched: only exact matches of known labels change.
 */
export const ADMIN_LANGUAGES = [
  { code: 'en', label: 'English' },
  { code: 'fr', label: 'Français' },
]

const STORAGE_KEY = 'kibeho.adminLanguage'
const EVENT = 'kibeho:admin-language'
const ATTRIBUTES = ['placeholder', 'title', 'aria-label', 'alt']
const SKIP = 'script, style, textarea, input, select[data-no-translate], [contenteditable="true"], .ProseMirror, .tiptap, [data-no-translate]'

const DICTIONARIES = { fr: normalizeKeys(fr.strings) }
const PATTERNS = { fr: fr.patterns || [] }

function normalizeKeys(map) {
  const out = {}
  Object.entries(map).forEach(([key, value]) => {
    out[clean(key.replace(/&amp;/g, '&'))] = value
  })
  return out
}

function clean(text) {
  return String(text).replace(/\s+/g, ' ').trim()
}

export function getAdminLanguage() {
  try {
    const code = localStorage.getItem(STORAGE_KEY)
    return ADMIN_LANGUAGES.some((lang) => lang.code === code) ? code : 'en'
  } catch {
    return 'en'
  }
}

export function setAdminLanguage(code) {
  try {
    localStorage.setItem(STORAGE_KEY, code)
  } catch {
    /* private mode: the choice lasts for this page only */
  }
  window.dispatchEvent(new CustomEvent(EVENT, { detail: code }))
}

export function useAdminLanguage() {
  const [code, setCode] = useState(getAdminLanguage)
  useEffect(() => {
    const onChange = (event) => setCode(event.detail)
    window.addEventListener(EVENT, onChange)
    return () => window.removeEventListener(EVENT, onChange)
  }, [])
  return [code, setAdminLanguage]
}

/** Translate one label in code (for text built in JavaScript, e.g. confirm dialogs). */
export function adminText(text, code = getAdminLanguage()) {
  return translate(text, code) ?? text
}

function translate(raw, code) {
  const dict = DICTIONARIES[code]
  if (!dict || raw == null) return null
  const text = clean(raw)
  if (!text) return null
  if (dict[text] !== undefined) return dict[text]

  // "Settings · Not set yet": translate each part.
  if (text.includes(' · ')) {
    const parts = text.split(' · ')
    const done = parts.map((part) => translate(part, code))
    if (done.some((part) => part != null)) return parts.map((part, i) => done[i] ?? part).join(' · ')
  }

  // "Label:" / "Label…" / "Label (3)" follow the plain label.
  const tail = text.match(/^(.*?)(\s*(?::|…|\.\.\.|\(\d+\)))$/)
  if (tail && tail[1] && dict[tail[1]] !== undefined) return dict[tail[1]] + tail[2]

  for (const [pattern, replace] of PATTERNS[code]) {
    const match = text.match(pattern)
    if (!match) continue
    const out = typeof replace === 'function' ? replace(match, (s) => dict[clean(s)] ?? s) : text.replace(pattern, replace)
    if (out != null) return out
  }
  return null
}

const originals = new WeakMap() // text node → English text
const attrOriginals = new WeakMap() // element → { attr: English }
const touched = new Set()

function skipped(node) {
  const el = node.nodeType === 1 ? node : node.parentElement
  return !el || Boolean(el.closest(SKIP))
}

function translateTextNode(node, code) {
  if (skipped(node)) return
  const current = node.nodeValue
  const known = originals.get(node)
  // React wrote new English text into this node since we translated it.
  const source = known && current === known.fr ? known.en : current
  const next = translate(source, code)
  if (next == null) {
    if (known && current !== known.fr) originals.delete(node)
    return
  }
  const lead = source.match(/^\s*/)[0]
  const trail = source.match(/\s*$/)[0]
  const value = `${lead}${next}${trail}`
  originals.set(node, { en: source, fr: value })
  touched.add(node)
  if (current !== value) node.nodeValue = value
}

function translateAttributes(el, code) {
  if (el.closest(SKIP) && !el.matches('input, textarea, select')) return
  ATTRIBUTES.forEach((attr) => {
    if (!el.hasAttribute(attr)) return
    const saved = attrOriginals.get(el) || {}
    const current = el.getAttribute(attr)
    const source = saved[attr] && current === saved[attr].fr ? saved[attr].en : current
    const next = translate(source, code)
    if (next == null) return
    saved[attr] = { en: source, fr: next }
    attrOriginals.set(el, saved)
    touched.add(el)
    if (current !== next) el.setAttribute(attr, next)
  })
}

function translateTree(root, code) {
  if (root.nodeType === 3) {
    translateTextNode(root, code)
    return
  }
  if (root.nodeType !== 1) return
  translateAttributes(root, code)
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT)
  let node = walker.nextNode()
  while (node) {
    if (node.nodeType === 3) translateTextNode(node, code)
    else translateAttributes(node, code)
    node = walker.nextNode()
  }
}

function restoreEnglish() {
  touched.forEach((node) => {
    if (node.nodeType === 3) {
      const saved = originals.get(node)
      if (saved && node.nodeValue === saved.fr) node.nodeValue = saved.en
      originals.delete(node)
    } else {
      const saved = attrOriginals.get(node) || {}
      Object.entries(saved).forEach(([attr, pair]) => {
        if (node.getAttribute(attr) === pair.fr) node.setAttribute(attr, pair.en)
      })
      attrOriginals.delete(node)
    }
  })
  touched.clear()
}

/** Keep the whole admin (and its pop-up dialogs) in the chosen language while mounted. */
export function useAdminTranslation(code) {
  useEffect(() => {
    if (!DICTIONARIES[code]) return undefined
    const root = document.body
    document.documentElement.dataset.adminLang = code
    translateTree(root, code)
    const observer = new MutationObserver((records) => {
      records.forEach((record) => {
        if (record.type === 'characterData') translateTextNode(record.target, code)
        else if (record.type === 'attributes') translateAttributes(record.target, code)
        else record.addedNodes.forEach((node) => translateTree(node, code))
      })
    })
    observer.observe(root, { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ATTRIBUTES })
    return () => {
      observer.disconnect()
      restoreEnglish()
      delete document.documentElement.dataset.adminLang
    }
  }, [code])
}
