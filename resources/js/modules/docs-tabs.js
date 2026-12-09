// docs-tabs.js — what a documentation `{% tabs %}` group needs on top of the
// plain switching tabs.js already does (GitbookRenderer::renderTabs()):
//
//   - the row never wraps; when it is wider than the column it scrolls, and
//     this module shows the ‹ › arrows and fades the cut-off edge(s) only
//     while something is actually cut off;
//   - every tab has an address (`#aba-{slug}`, the button's id): the link
//     button copies the open tab's, a click on a tab puts it in the URL, and
//     arriving at (or jumping to) one opens it — and any tab around it, since
//     groups nest;
//   - `revealTarget()`, for docs-anchors.js and docs-toc.js: a heading inside
//     a closed tab has no box to scroll to until its tab is opened.

import {closeAllTabs, markSelectedTrigger, openTab, unmarkAllTriggers} from './tabs'

const initialized = new WeakSet()

/** The href whose hash was last acted on, so a re-init after a slot swap does not jump again. */
let handledHref = null

function config(trigger) {
    return trigger.dataset.akTabs ? JSON.parse(trigger.dataset.akTabs) : {}
}

/** Selects a tab exactly the way a click would, without being a click (no URL change). */
function select(trigger) {
    const data = config(trigger)
    if (!data.targetId || !data.targetContainerId) return

    closeAllTabs(data.targetContainerId)
    unmarkAllTriggers(data.targetContainerId, data)
    markSelectedTrigger(trigger, data)
    openTab(data.targetId)
}

/**
 * Opens every closed tab the element sits in, outermost first, and the tab the
 * element IS, when it is one. Returns what to scroll to: the group, for a tab
 * (the button alone would land the panel's top under the fold of the row),
 * otherwise the element itself.
 */
export function revealTarget(el) {
    if (!el) return el

    const panels = []
    for (let p = el.parentElement?.closest('[role="tabpanel"]'); p; p = p.parentElement?.closest('[role="tabpanel"]')) {
        panels.unshift(p)
    }
    panels.forEach((panel) => {
        const trigger = document.querySelector(`[role="tab"][aria-controls="${CSS.escape(panel.id)}"]`)
        if (trigger && trigger.getAttribute('aria-selected') !== 'true') select(trigger)
    })

    if (el.matches('[data-ak-doc-tabs] [role="tab"]')) {
        select(el)
        refresh(el.closest('[data-ak-doc-tabs]'))
        return el.closest('[data-ak-doc-tabs]')
    }

    return el
}

function urlFor(id) {
    return location.origin + location.pathname + location.search + '#' + id
}

/** Arrows and fades from the row's scroll position. */
function refresh(group) {
    const list = group?.querySelector('[role="tablist"]')
    if (!list) return

    const max = list.scrollWidth - list.clientWidth
    const overflows = max > 1
    const atStart = list.scrollLeft <= 1
    const atEnd = list.scrollLeft >= max - 1

    group.querySelectorAll('[data-ak-doc-tabs-scroll]').forEach((arrow) => {
        arrow.classList.toggle('hidden', !overflows)
        arrow.disabled = arrow.dataset.akDocTabsScroll === '-1' ? atStart : atEnd
    })

    if (!overflows || (atStart && atEnd)) delete list.dataset.fade
    else list.dataset.fade = atStart ? 'end' : atEnd ? 'start' : 'both'
}

function openFromHash() {
    if (location.href === handledHref) return
    handledHref = location.href

    const id = decodeURIComponent(location.hash.slice(1))
    const target = id ? document.getElementById(id) : null
    if (!target?.closest('.html-content')) return

    const hiddenBefore = target.closest('.hidden') !== null
    const isTab = target.matches('[data-ak-doc-tabs] [role="tab"]')
    if (!hiddenBefore && !isTab) return // the browser's own jump already landed

    revealTarget(target)
    ;(isTab ? target.closest('[data-ak-doc-tabs]') : target).scrollIntoView({block: 'start'})
}

document.addEventListener('click', async (e) => {
    const arrow = e.target.closest('[data-ak-doc-tabs-scroll]')
    if (arrow) {
        const list = arrow.closest('[data-ak-doc-tabs]')?.querySelector('[role="tablist"]')
        list?.scrollBy({left: Number(arrow.dataset.akDocTabsScroll) * list.clientWidth * 0.75, behavior: 'smooth'})
        return
    }

    const copy = e.target.closest('[data-ak-doc-tab-link]')
    if (copy) {
        const active = copy.closest('[data-ak-doc-tabs]')?.querySelector('[role="tab"][aria-selected="true"]')
        if (!active?.id) return

        const url = urlFor(active.id)
        history.replaceState(null, '', '#' + active.id)
        handledHref = location.href
        try {
            await navigator.clipboard.writeText(url)
            window.Toast?.show('Link da aba copiado.')
        } catch (_) {
            window.Toast?.open({content: url, title: 'Copie o link', type: 'warning'})
        }
        return
    }

    // A tab picked by hand goes into the address bar, so the URL someone copies
    // from the browser opens the same tab. tabs.js does the switching itself.
    // (tabs.js's Arrow-key navigation arrives here as a `.click()` too, which
    // is right: it is the reader choosing a tab.)
    const tab = e.target.closest('[data-ak-doc-tabs] [role="tab"][id]')
    if (tab) {
        history.replaceState(null, '', '#' + tab.id)
        handledHref = location.href
    }
})

// A link to `#aba-…` typed in the address bar, or the back button.
window.addEventListener('hashchange', openFromHash)

export function init() {
    document.querySelectorAll('[data-ak-doc-tabs]').forEach((group) => {
        if (initialized.has(group)) return
        initialized.add(group)

        const list = group.querySelector('[role="tablist"]')
        if (!list) return

        list.addEventListener('scroll', () => refresh(group), {passive: true})
        // Also what notices a group inside a closed tab: it measures 0 wide
        // until that tab opens.
        new ResizeObserver(() => refresh(group)).observe(list)
        refresh(group)
    })

    openFromHash()
}
