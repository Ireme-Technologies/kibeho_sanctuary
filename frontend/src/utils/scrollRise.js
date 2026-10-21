/**
 * Scroll-rise for public pages.
 * Every section and card lifts into view. Cards also scale up, staggered,
 * so a row arrives one piece at a time.
 */

const CANDIDATE_SELECTOR = [
  'section',
  'header',
  'article',
  'li',
  '[class*="card"]',
  '[class*="Card"]',
  '[class*="paragraph"]',
  '[class*="blockHeading"]',
  '[class*="sectionHead"]',
  '[class*="youtubeBlock"]',
  '[class*="galleryItem"]',
  '[class*="historyFigure"]',
  '[class*="scheduleRow"]',
  '[class*="intro"]',
  '[class*="note"]',
  '[class*="lead"]',
].join(',')

const BLOCK_LOCALS = new Set([
  'paragraph',
  'note',
  'intro',
  'lead',
  'blockHeading',
  'sectionHead',
  'youtubeBlock',
  'galleryItem',
  'historyFigure',
  'scheduleRow',
])

const ROW_PARENTS = new Set(['steps', 'namedCards', 'inviteList'])

function classText(el) {
  return typeof el.className === 'string' ? el.className : ''
}

function localNames(el) {
  const names = []
  for (const token of classText(el).split(/\s+/)) {
    if (!token) continue
    const doubled = token.match(/__([A-Za-z][A-Za-z0-9]*)/)
    if (doubled) {
      names.push(doubled[1])
      continue
    }
    const singled = token.match(/_([A-Za-z][A-Za-z0-9]*)_/)
    if (singled) {
      names.push(singled[1])
      continue
    }
    names.push(token)
  }
  return names
}

function isCardLocal(local) {
  if (local === 'card') return true
  if (/^card[A-Z]/.test(local)) return false
  return /Card$/.test(local)
}

function isRepeatedArticle(el) {
  const parent = el.parentElement
  if (!parent) return false
  let count = 0
  for (const child of parent.children) {
    if (child.tagName === 'ARTICLE' && ++count > 1) return true
  }
  return false
}

function isCardElement(el) {
  if (localNames(el).some(isCardLocal)) return true
  return el.tagName === 'ARTICLE' && isRepeatedArticle(el)
}

function isRowItem(el) {
  if (el.tagName !== 'LI' || !el.parentElement) return false
  return localNames(el.parentElement).some((name) => ROW_PARENTS.has(name))
}

function isBlockElement(el) {
  if (el.closest('header')) return false
  if (isRowItem(el)) return true
  return localNames(el).some((name) => BLOCK_LOCALS.has(name))
}

function isGroupElement(el) {
  if (el.tagName === 'SECTION' || el.tagName === 'HEADER') return true
  return el.tagName === 'ARTICLE' && !isCardElement(el)
}

function ignored(el) {
  return Boolean(el.closest('footer, [role="dialog"], [aria-modal="true"], [data-no-rise]'))
}

function insideCard(el) {
  let parent = el.parentElement
  while (parent) {
    if (isCardElement(parent)) return true
    parent = parent.parentElement
  }
  return false
}

function hasSize(el) {
  const rect = el.getBoundingClientRect()
  return rect.width >= 8 && rect.height >= 8
}

function inViewNow(el) {
  const rect = el.getBoundingClientRect()
  const height = window.innerHeight || document.documentElement.clientHeight
  return rect.bottom > 0 && rect.top < height * 0.94 && rect.width >= 8 && rect.height >= 8
}

function pruneAncestors(elements) {
  const set = new Set(elements)
  return elements.filter((el) => {
    for (const other of set) {
      if (other !== el && el.contains(other)) return false
    }
    return true
  })
}

function containedIn(el, targets) {
  for (const target of targets) {
    if (target !== el && target.contains(el)) return true
  }
  return false
}

function isHeldEntrance(el) {
  if (!el || el.hasAttribute('data-rise') || el.hasAttribute('data-rise-show')) return false
  const style = getComputedStyle(el)
  if (Number(style.opacity) !== 0) return false
  return Boolean(style.transform && style.transform !== 'none')
}

function releaseHeldContent(el) {
  let parent = el.parentElement
  while (parent && parent !== document.body) {
    if (isHeldEntrance(parent)) parent.setAttribute('data-rise-show', '')
    parent = parent.parentElement
  }
  el.querySelectorAll('[class]').forEach((node) => {
    if (isHeldEntrance(node)) node.setAttribute('data-rise-show', '')
  })
}

function kindOf(el) {
  return isCardElement(el) || isRowItem(el) ? 'card' : 'block'
}

function withSectionLeads(root, targets) {
  const set = new Set(targets)
  const sections = [...root.querySelectorAll('section')]
  if (root.tagName === 'SECTION') sections.unshift(root)
  sections.forEach((section) => {
    if (ignored(section) || set.has(section)) return
    if (![...set].some((el) => section.contains(el))) return

    const heading = [...section.querySelectorAll('h1, h2, h3')].find((node) => !containedIn(node, set))
    if (!heading) return

    let lead = heading
    let parent = heading.parentElement
    while (parent && parent !== section && !containedIn(parent, set) && ![...set].some((el) => parent.contains(el))) {
      lead = parent
      parent = parent.parentElement
    }
    if (lead === section || set.has(lead) || containedIn(lead, set)) return
    if (lead.hasAttribute('data-rise') || lead.querySelector('[data-rise]')) return
    if (!hasSize(lead)) return
    set.add(lead)
    targets.push(lead)
  })
  return targets
}

function collect(scope) {
  const found = []
  scope.querySelectorAll(CANDIDATE_SELECTOR).forEach((el) => {
    if (ignored(el) || el.hasAttribute('data-rise')) return
    if (el.querySelector('[data-rise]')) return
    const card = isCardElement(el)
    const block = !card && isBlockElement(el)
    const group = !card && !block && isGroupElement(el)
    if (!card && !block && !group) return
    if ((block || group) && insideCard(el)) return
    if (!hasSize(el)) return
    found.push(el)
  })
  return withSectionLeads(scope, pruneAncestors(found))
}

function scopesOf(page) {
  const main = page.querySelector('main')
  if (!main) return []
  return [main, ...page.querySelectorAll(':scope > section')]
}

function watchEnd(el, signal) {
  const onEnd = (event) => {
    if (event.target !== el || el.getAttribute('data-rise') !== 'in') return
    el.setAttribute('data-rise', 'done')
    el.style.removeProperty('--rise-delay')
  }
  el.addEventListener('animationend', onEnd, { signal })
}

function releaseWaitingAncestors(el, observer) {
  let parent = el.parentElement
  while (parent) {
    if (parent.getAttribute('data-rise') === 'wait') {
      observer.unobserve(parent)
      parent.removeAttribute('data-rise')
      parent.style.removeProperty('--rise-delay')
    }
    parent = parent.parentElement
  }
}

const STAGGER_MS = 140

function reveal(el, signal, delay = 0) {
  if (el.getAttribute('data-rise') === 'in' || el.getAttribute('data-rise') === 'done') return
  releaseHeldContent(el)
  el.setAttribute('data-rise-kind', kindOf(el))
  el.style.setProperty('--rise-delay', `${delay}ms`)
  el.setAttribute('data-rise', 'in')
  watchEnd(el, signal)
}

function arm(elements, observer, signal) {
  const groups = new Map()
  elements.forEach((el) => {
    const key = el.parentElement || el
    if (!groups.has(key)) groups.set(key, [])
    groups.get(key).push(el)
  })

  groups.forEach((group) => {
    const visible = []
    group.forEach((el) => {
      releaseWaitingAncestors(el, observer)
      el.setAttribute('data-rise-kind', kindOf(el))
      releaseHeldContent(el)
      if (inViewNow(el)) visible.push(el)
      else {
        el.style.setProperty('--rise-delay', '0ms')
        el.setAttribute('data-rise', 'wait')
        observer.observe(el)
      }
    })
    visible.forEach((el, index) => reveal(el, signal, Math.min(index, 7) * STAGGER_MS))
  })
}

export function bindScrollRise(page) {
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (reduce || !page) return () => {}

  const motion = new AbortController()
  const observer = new IntersectionObserver(
    (entries) => {
      const groups = new Map()
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return
        observer.unobserve(entry.target)
        const key = entry.target.parentElement || entry.target
        if (!groups.has(key)) groups.set(key, [])
        groups.get(key).push(entry.target)
      })
      groups.forEach((group) => {
        group.forEach((el, index) => reveal(el, motion.signal, Math.min(index, 7) * STAGGER_MS))
      })
    },
    { threshold: 0, rootMargin: '0px 0px 12% 0px' },
  )

  const syncPassed = () => {
    page.querySelectorAll('[data-rise="wait"]').forEach((el) => {
      const rect = el.getBoundingClientRect()
      if (rect.bottom > 0) return
      observer.unobserve(el)
      el.setAttribute('data-rise', 'done')
      el.style.removeProperty('--rise-delay')
    })
  }

  const scan = () => {
    const batch = []
    scopesOf(page).forEach((scope) => {
      batch.push(...collect(scope))
    })
    if (batch.length) arm(batch, observer, motion.signal)
    syncPassed()
  }

  scan()

  let frame = 0
  const onMutate = () => {
    cancelAnimationFrame(frame)
    frame = requestAnimationFrame(scan)
  }
  const mutations = new MutationObserver(onMutate)
  mutations.observe(page, { childList: true, subtree: true })
  window.addEventListener('scroll', syncPassed, { passive: true, signal: motion.signal })

  const rescue = window.setInterval(() => {
    syncPassed()
    page.querySelectorAll('[data-rise="wait"]').forEach((el) => {
      if (!inViewNow(el)) return
      observer.unobserve(el)
      reveal(el, motion.signal)
    })
  }, 1200)

  return () => {
    cancelAnimationFrame(frame)
    window.clearInterval(rescue)
    motion.abort()
    mutations.disconnect()
    observer.disconnect()
    page.querySelectorAll('[data-rise], [data-rise-show]').forEach((el) => {
      el.removeAttribute('data-rise')
      el.removeAttribute('data-rise-kind')
      el.removeAttribute('data-rise-show')
      el.style.removeProperty('--rise-delay')
    })
  }
}
