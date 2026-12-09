// Click events are delegated — no guards needed, works with dynamic content.
// init() handles selectedOnInit only, using WeakSet to avoid re-running on slot updates.

const initialized = new WeakSet()
const NEXT_KEYS = ['ArrowRight', 'ArrowDown']
const PREV_KEYS = ['ArrowLeft', 'ArrowUp']

document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-ak-tabs]')
    if (!trigger) return

    const data = trigger.dataset.akTabs ? JSON.parse(trigger.dataset.akTabs) : {}
    if (!data.targetId || !data.targetContainerId) return

    closeAllTabs(data.targetContainerId)
    unmarkAllTriggers(data.targetContainerId, data)
    markSelectedTrigger(trigger, data)
    openTab(data.targetId)
})

// Roving-tabindex keyboard nav: Arrow keys / Home / End move between triggers
// that share the same targetContainerId, matching the native tablist pattern.
document.addEventListener('keydown', (e) => {
    if (![...NEXT_KEYS, ...PREV_KEYS, 'Home', 'End'].includes(e.key)) return

    const trigger = e.target.closest('[data-ak-tabs]')
    if (!trigger) return

    const data = trigger.dataset.akTabs ? JSON.parse(trigger.dataset.akTabs) : {}
    if (!data.targetContainerId) return

    const group = siblingTriggers(data.targetContainerId)
    const currentIndex = group.indexOf(trigger)
    if (currentIndex === -1) return

    let nextIndex = currentIndex
    if (NEXT_KEYS.includes(e.key)) nextIndex = (currentIndex + 1) % group.length
    else if (PREV_KEYS.includes(e.key)) nextIndex = (currentIndex - 1 + group.length) % group.length
    else if (e.key === 'Home') nextIndex = 0
    else if (e.key === 'End') nextIndex = group.length - 1

    e.preventDefault()
    group[nextIndex].focus()
    group[nextIndex].click()
})

function siblingTriggers(targetContainerId) {
    return Array.from(document.querySelectorAll('[data-ak-tabs]')).filter((el) => {
        const data = el.dataset.akTabs ? JSON.parse(el.dataset.akTabs) : {}
        return data.targetContainerId === targetContainerId
    })
}

export function init() {
    document.querySelectorAll('[data-ak-tabs]').forEach((trigger) => {
        if (initialized.has(trigger)) return
        initialized.add(trigger)

        const data = trigger.dataset.akTabs ? JSON.parse(trigger.dataset.akTabs) : {}
        if (data.selectedOnInit === true) {
            closeAllTabs(data.targetContainerId)
            unmarkAllTriggers(data.targetContainerId, data)
            markSelectedTrigger(trigger, data)
            openTab(data.targetId)
        }
    })
}

export function openTab(targetId) {
    const tab = document.getElementById(targetId)
    if (tab) tab.classList.remove('hidden')
}

export function closeAllTabs(targetContainerId) {
    const container = document.getElementById(targetContainerId)
    if (!container) return

    Array.from(container.children).forEach((tab) => tab.classList.add('hidden'))
}

export function markSelectedTrigger(trigger, data) {
    data.inactiveClasses.forEach((c) => trigger.classList.remove(c))
    data.activeClasses.forEach((c) => trigger.classList.add(c))

    trigger.setAttribute('aria-selected', 'true')
    trigger.setAttribute('tabindex', 0)

    revealInList(trigger)
}

// Scrolls the trigger's own list just enough to show it whole — the list only,
// never the page (`scrollIntoView` would also scroll the window, on load, to
// every group whose first tab is selected). It used to set
// `scrollLeft = offsetLeft`, which measures from the offsetParent rather than
// the list and threw every click's tab against the left edge.
function revealInList(trigger) {
    const list = trigger.parentNode
    const lr = list.getBoundingClientRect()
    const tr = trigger.getBoundingClientRect()
    if (!lr.width || !tr.width) return // hidden: nothing to measure

    // Room for the faded edge docs-tabs draws over a cut-off side.
    const pad = 40
    if (tr.left < lr.left) list.scrollLeft -= lr.left - tr.left + pad
    else if (tr.right > lr.right) list.scrollLeft += tr.right - lr.right + pad

    if (tr.top < lr.top) list.scrollTop -= lr.top - tr.top
    else if (tr.bottom > lr.bottom) list.scrollTop += tr.bottom - lr.bottom
}

export function unmarkAllTriggers(targetContainerId, data) {
    document.querySelectorAll('[data-ak-tabs]').forEach((trigger) => {
        const triggerData = trigger.dataset.akTabs ? JSON.parse(trigger.dataset.akTabs) : {}
        if (triggerData.targetContainerId !== targetContainerId) return

        data.activeClasses.forEach((c) => trigger.classList.remove(c))
        data.inactiveClasses.forEach((c) => trigger.classList.add(c))

        trigger.setAttribute('aria-selected', 'false')
        trigger.setAttribute('tabindex', -1)
    })
}
