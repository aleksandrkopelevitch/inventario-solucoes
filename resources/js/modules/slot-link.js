/**
 * A link whose next page is fetched as JSON and swapped in place, instead of
 * loading the whole screen again.
 *
 *   <a href="{{ $paginator->nextPageUrl() }}" data-ak-slot-link>Mais antigas</a>
 *
 * The href is a real URL that answers HTML to a navigation and
 * `{updatableSlots: [...]}` to `Accept: application/json` (the controller's
 * `wantsJson()` branch) — so a new tab, a reload or a failed fetch still land
 * on the right page. Made for the "Monitoramento Digibee" feed: a page of 25
 * executions used to re-render the board's cards and its activity chart, which
 * cost seconds on VTEX's three days (2026-12-16).
 *
 * - **History works as it did with full pages.** Each swap pushes its URL; Back
 *   and Forward fetch the URL they land on and swap it again. The entry the
 *   screen was opened on is marked on the first swap, so Back to it redraws it
 *   too, instead of leaving the last page under the first page's URL.
 * - **A late answer is dropped**: only the newest click is drawn.
 * - **The slot shows it is loading**: the closest element with an id — the
 *   slot the link lives in, since a slot is swapped by its id — carries
 *   `aria-busy="true"` until its page arrives; the view styles it
 *   (`aria-busy:opacity-60` on the board's feed). A swap replaces the element,
 *   mark and all; a failed fetch navigates away.
 * - **The fragment is where the screen goes** (`#ultimas-execucoes`), as the
 *   browser would on a navigation; fetch() never sends it.
 * - A modified click (new tab, new window) is left to the browser.
 *
 * The JSON response is never cached by the browser (`PreventJsonResponseCaching`),
 * which is what keeps Back from showing the payload as a page.
 */

import * as ajaxModule from './ajax.js'
import {updateSlots} from './ajax-slot.js'

let turn = 0

async function swap(url) {
    const mine = ++turn
    const response = await ajaxModule.init('GET', url)
    const data = await response.json()

    if (mine !== turn) return false

    updateSlots(data)

    const target = new URL(url, location.href).hash.slice(1)
    if (target) document.getElementById(target)?.scrollIntoView({block: 'start'})

    return true
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-ak-slot-link]')
    if (!link || event.defaultPrevented) return
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return

    event.preventDefault()
    const url = link.href
    const slot = link.closest('[id]')
    slot?.setAttribute('aria-busy', 'true')

    if (history.state?.akSlotLink !== true) history.replaceState({akSlotLink: true}, '', location.href)

    swap(url)
        .then((drawn) => {
            if (!drawn) return

            history.pushState({akSlotLink: true}, '', url)
            // An answer with nothing for this slot leaves it on screen: unmark it.
            slot?.removeAttribute('aria-busy')
        })
        .catch(() => {
            location.href = url
        })
})

window.addEventListener('popstate', (event) => {
    if (event.state?.akSlotLink !== true) return

    swap(location.href).catch(() => location.reload())
})

export function init() {}
