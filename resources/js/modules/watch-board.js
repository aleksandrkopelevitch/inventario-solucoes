// watch-board.js — the board of "Acompanhamento": Kanban or list, which columns a
// person keeps open, dragging, and the card a mail's link asks for.
//
// The server draws the default (the columns of the work open, the rest closed)
// and redraws it on every slot swap, so the choice lives here, per browser.
// Clicks are what is recorded, not `toggle`: that event also fires for a
// <details> the parser opened, and would save the default over the choice.
// A group with no name (a filter is on) is always open and never remembered.
//
// Dragging works the same in both views, since they are the same markup. Without a
// mouse, "Mover para" in the panel does it.

import * as ajaxModule from './ajax'
import { updateSlots } from './ajax-slot'

const VIEW_KEY = 'ak-watch-view' // also read by the inline script of watch/index.blade.php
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

/* ------------------------------------------------------------------ */
/*  Kanban or list                                                     */
/* ------------------------------------------------------------------ */

const board = () => document.querySelector('[data-ak-watch-view]')

function markView() {
    document.querySelectorAll('[data-ak-watch-show]').forEach((button) => {
        button.setAttribute('aria-pressed', String(button.dataset.akWatchShow === board()?.dataset.akWatchView))
    })
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-ak-watch-show]')
    if (!button || !board()) return

    board().dataset.akWatchView = button.dataset.akWatchShow
    markView()

    try {
        localStorage.setItem(VIEW_KEY, button.dataset.akWatchShow)
    } catch {
        // Storage is blocked: it lasts until the page is left.
    }
})

// A swap redraws the columns: each goes back to where it was scrolled.
const scrolled = {}

document.addEventListener('scroll', (event) => {
    if (!event.target.matches?.('[data-ak-watch-cards]')) return
    scrolled[event.target.parentElement.dataset.akWatchColumn] = event.target.scrollTop
}, true)

/* ------------------------------------------------------------------ */
/*  Dragging                                                           */
/* ------------------------------------------------------------------ */

let dragged = null
let lastMove = 0
let moves = Promise.resolve()

function clearMarks() {
    document.querySelectorAll('[data-over], [data-drop]').forEach((el) => {
        el.removeAttribute('data-over')
        el.removeAttribute('data-drop')
    })
}

/** Where a drop would land: the column and, if its order can be chosen, the card it goes before. */
function target(event) {
    const column = event.target.closest?.('[data-ak-watch-column]')
    if (!dragged || !column) return null

    const ordered = column.open && dragged.dataset.akWatchId && column.dataset.akWatchColumn !== 'done'
    const cards = ordered ? [...column.querySelectorAll('[data-ak-watch-id]')].filter((card) => card !== dragged) : []
    const next = cards.find((card) => {
        const box = card.getBoundingClientRect()
        return event.clientY < box.top + box.height / 2
    })

    return { column, ordered, next }
}

document.addEventListener('dragstart', (event) => {
    dragged = event.target.closest?.('[data-ak-watch-move]') ?? null
    if (!dragged) return

    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', dragged.innerText)
    dragged.setAttribute('data-dragging', '')
})

document.addEventListener('dragover', (event) => {
    const to = target(event)
    clearMarks()
    if (!to) return

    event.preventDefault()
    event.dataTransfer.dropEffect = 'move'
    to.column.setAttribute('data-over', '')
    to.next?.setAttribute('data-drop', '')
})

document.addEventListener('drop', (event) => {
    const to = target(event)
    if (!to) return

    event.preventDefault()
    const same = dragged.closest('[data-ak-watch-column]') === to.column
    const cards = [...to.column.querySelectorAll('[data-ak-watch-id]')]
    const stays = same && (!to.ordered || cards[cards.indexOf(dragged) + 1] === to.next)
    if (!stays) move(dragged, to)
})

document.addEventListener('dragend', () => {
    dragged?.removeAttribute('data-dragging')
    dragged = null
    clearMarks()
})

/** The card goes at once and comes back if the server refuses. */
function move(card, { column, ordered, next }) {
    const data = new FormData()
    data.append('column', column.dataset.akWatchColumn)
    if (ordered) data.append('before', next?.dataset.akWatchId ?? '')
    card.dataset.akWatchItems?.split(',').forEach((id) => data.append('items[]', id))

    const [home, after] = [card.parentElement, card.nextSibling]
    column.querySelector('[data-ak-watch-cards]').insertBefore(card, next ?? null)

    // One at a time, in the order they were made; only the last answer is drawn, or
    // an older one would undo on screen what was dragged meanwhile.
    const turn = ++lastMove
    moves = moves.then(async () => {
        try {
            const response = await ajaxModule.init('POST', card.dataset.akWatchMove, data)
            const answer = await response.json()
            if (turn === lastMove) updateSlots(answer)
        } catch (error) {
            home.insertBefore(card, after?.parentNode === home ? after : null)
            const answer = await error.response?.json().catch(() => null)
            Toast.show(answer?.message ?? 'Não foi possível mover. Tente de novo.', 'warning')
            // What is missing (an owner) is filled in on its panel.
            if (error.response?.status === 422 && card.dataset.akWatchId) card.click()
        }
    })
}

export function init() {
    if (!board()) return

    markView()
    const saved = read()

    document.querySelectorAll('[data-ak-watch-group]').forEach((group) => {
        const open = saved[group.dataset.akWatchGroup]
        if (typeof open === 'boolean') group.open = open
    })

    document.querySelectorAll('[data-ak-watch-cards]').forEach((cards) => {
        cards.scrollTop = scrolled[cards.parentElement.dataset.akWatchColumn] ?? 0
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
