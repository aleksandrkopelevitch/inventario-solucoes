// docs-code.js — wraps read-only documentation code blocks (`.html-content
// pre`, rendered by GitbookRenderer from fenced ``` blocks) in a permanent
// panel with a header bar (label + an ALWAYS-VISIBLE "Copiar" button — not
// hover-reveal), and paints the code with highlight.js. A block longer than
// COLLAPSE_AFTER lines starts collapsed, with a bar to expand and collapse it.
// Scoped to [data-ak-docs-content] so it never touches any other
// `.html-content` (the assistant's chat replies, for one).
//
// Structural (wraps each <pre> once), so it needs a real init() with a
// WeakSet, unlike the page-level "Copiar Markdown" button (docs-copy.js),
// which is pure delegation.

const enhanced = new WeakSet()

// Past this many lines a block starts collapsed, faded at the bottom, with a
// bar to expand it (and, once expanded, to collapse it back). The 25 is also
// in app.css (`.is-collapsed pre`'s max-height) — change both.
const COLLAPSE_AFTER = 25

const CHEVRON_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5"/></svg>'

const COPY_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg>'

// The grammars are a chunk of their own (see docs-highlight.js) and this is
// where it gets fetched — once per page load, and only from a page that has
// at least one code block. Held as the PROMISE, not the module, so several
// init() passes (a slot swap mid-flight) share one request.
let highlighter = null

function loadHighlighter() {
    if (!highlighter) highlighter = import('./docs-highlight.js')

    return highlighter
}

function buildPanel(pre) {
    const panel = document.createElement('div')
    panel.className = 'ak-code-panel'

    const header = document.createElement('div')
    header.className = 'ak-code-header'
    header.innerHTML = `
        <span class="ak-code-label">Código</span>
        <button type="button" class="ak-code-copy" aria-label="Copiar código">
            ${COPY_ICON}<span data-label>Copiar</span>
        </button>
    `

    pre.parentNode.insertBefore(panel, pre)
    panel.appendChild(header)
    panel.appendChild(pre)

    const lines = lineCount(pre.dataset.akCode)
    if (lines > COLLAPSE_AFTER) {
        const toggle = document.createElement('button')
        toggle.type = 'button'
        toggle.className = 'ak-code-toggle'
        toggle.dataset.lines = String(lines)
        panel.appendChild(toggle)
        setCollapsed(panel, true)
    }

    return panel
}

/** Lines as the reader sees them: a fence's trailing newline is not a line. */
function lineCount(text) {
    return (text ?? '').replace(/\n$/, '').split('\n').length
}

function setCollapsed(panel, collapsed) {
    const toggle = panel.querySelector('.ak-code-toggle')
    if (!toggle) return

    panel.classList.toggle('is-collapsed', collapsed)
    toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true')
    toggle.innerHTML = `${CHEVRON_ICON}<span></span>`
    toggle.querySelector('span').textContent = collapsed
        ? `Expandir código (${toggle.dataset.lines} linhas)`
        : 'Recolher código'
}

document.addEventListener('click', (e) => {
    const toggle = e.target.closest('.ak-code-toggle')
    if (!toggle) return

    const panel = toggle.closest('.ak-code-panel')
    const collapsing = !panel.classList.contains('is-collapsed')
    setCollapsed(panel, collapsing)

    // Collapsing from far down a long block pulls the page up under the
    // reader by hundreds of lines; bring the block's top back instead of
    // leaving them somewhere in whatever came after it.
    if (collapsing && panel.getBoundingClientRect().top < 0) {
        panel.scrollIntoView({block: 'start'})
    }
})

document.addEventListener('click', async (e) => {
    const btn = e.target.closest('.ak-code-copy')
    if (!btn) return
    e.preventDefault()

    const pre = btn.closest('.ak-code-panel')?.querySelector('pre')
    const code = pre?.dataset.akCode ?? ''
    const label = btn.querySelector('[data-label]')

    try {
        await navigator.clipboard.writeText(code)
        btn.classList.add('is-copied')
        label.textContent = 'Copiado!'
        setTimeout(() => {
            btn.classList.remove('is-copied')
            label.textContent = 'Copiar'
        }, 1500)
    } catch {
        window.Toast?.show('Não foi possível copiar o código.', 'error')
    }
})

export function init() {
    const blocks = Array.from(document.querySelectorAll('[data-ak-docs-content] pre'))
        .filter((pre) => !enhanced.has(pre))

    if (blocks.length === 0) return

    blocks.forEach((pre) => {
        enhanced.add(pre)

        // Captured before the panel/button markup is built — otherwise the
        // button's own label would leak into the copied text. It is also what
        // makes "Copiar" immune to the highlighting below, which replaces the
        // <code> element's children with a tree of colored spans.
        pre.dataset.akCode = pre.textContent
        buildPanel(pre)
    })

    loadHighlighter()
        .then(({highlightBlock}) => {
            blocks.forEach((pre) => {
                // A code block holding a protected value is left UNPAINTED.
                // highlight.js rebuilds the block from its textContent, so the
                // lock's <button> would come back as the plain text "valor
                // protegido" — no click target, no way to reveal the value, and
                // nothing anywhere to say why. An `Authorization:` header in a
                // request sample is the main reason `{% secret %}` exists, so
                // this is a real case and not a corner one; monochrome code is
                // the cheaper half to give up.
                if (pre.querySelector('[data-ak-secret]')) return

                const language = highlightBlock(pre)
                if (!language) return

                const label = pre.closest('.ak-code-panel')?.querySelector('.ak-code-label')
                if (label) label.textContent = language
            })
        })
        .catch(() => {
            // Highlighting is decoration: the panel, its "Código" label and
            // the copy button are already in place and stay working.
        })
}
