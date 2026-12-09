// docs-tables.js — tells the reader a documentation table has more columns
// than the column shows. GitbookRenderer wraps every Markdown table in a
// horizontal scroller (`.ak-table-scroll`), and a cut-off table looked like a
// narrower table with a defect at its edge. While something is hidden, this
// sets `data-fade` on the scroller (app.css fades that side) and shows a
// "role para o lado" line under it, gone once the reader reaches the end.
//
// Per-element init (WeakSet): each scroller gets its own listeners. A table
// inside a closed tab measures 0 wide; the ResizeObserver sees it open.

const initialized = new WeakSet()

function refresh(box, hint) {
    const max = box.scrollWidth - box.clientWidth
    const overflows = max > 1
    const atStart = box.scrollLeft <= 1
    const atEnd = box.scrollLeft >= max - 1

    if (!overflows) delete box.dataset.fade
    else box.dataset.fade = atStart ? 'end' : atEnd ? 'start' : 'both'

    hint.classList.toggle('hidden', !overflows || atEnd)
}

export function init() {
    document.querySelectorAll('.html-content .ak-table-scroll').forEach((box) => {
        if (initialized.has(box)) return
        initialized.add(box)

        // The negative top margin collapses against the scroller's `my-6`, so
        // the line sits right under the table instead of a paragraph away. A
        // <div>, not a <p>: `.html-content p`'s margin is unlayered and would
        // beat the utility.
        const hint = document.createElement('div')
        hint.className = 'hidden -mt-5 mb-6 text-right text-xs text-muted'
        hint.setAttribute('aria-hidden', 'true')
        hint.textContent = 'Role para o lado para ver todas as colunas →'
        box.after(hint)

        box.addEventListener('scroll', () => refresh(box, hint), {passive: true})
        new ResizeObserver(() => refresh(box, hint)).observe(box)
        refresh(box, hint)
    })
}
