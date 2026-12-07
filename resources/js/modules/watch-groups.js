// watch-groups.js — which columns of "Acompanhamento" a person keeps open, and the
// card a mail's link asks for.
//
// The server draws the default (the columns of the work open, the rest closed)
// and redraws it on every slot swap, so the choice lives here, per browser.
// Clicks are what is recorded, not `toggle`: that event also fires for a
// <details> the parser opened, and would save the default over the choice.
// A group with no name (a filter is on) is always open and never remembered.

const KEY = 'ak-watch-groups'

function read() {
    try {
        return JSON.parse(localStorage.getItem(KEY)) ?? {}
    } catch {
        return {}
    }
}

document.addEventListener('click', (event) => {
    const group = event.target.closest('summary')?.parentElement
    if (!group?.dataset.akWatchGroup) return

    try {
        // The click comes before the browser toggles it.
        localStorage.setItem(KEY, JSON.stringify({ ...read(), [group.dataset.akWatchGroup]: !group.open }))
    } catch {
        // Storage is blocked: the group still opens, it is just not remembered.
    }
})

export function init() {
    const saved = read()

    document.querySelectorAll('[data-ak-watch-group]').forEach((group) => {
        const open = saved[group.dataset.akWatchGroup]
        if (typeof open === 'boolean') group.open = open
    })

    const asked = document.querySelector('[data-ak-watch-open]')
    if (!asked) return

    // Once: init() runs again on every slot swap, and a reload should not reopen it.
    asked.removeAttribute('data-ak-watch-open')
    const url = new URL(location.href)
    url.searchParams.delete('item')
    history.replaceState(null, '', url)
    asked.click()
}
