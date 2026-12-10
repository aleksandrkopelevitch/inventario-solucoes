/*------------------------------------------------
    UML diagrams written into a documentation page

    `{% uml type="…" title="…" %}{JSON}{% enduml %}` is validated by
    App\Support\Documentation\UmlDiagram and emitted by GitbookRenderer as a
    figure carrying the diagram as JSON (`data-ak-uml`), plus its text. This
    module draws the picture over it: the AUTHOR decided what is in the diagram
    and, for a structural one, the grid cell of every element; this file
    decides every shape, arrowhead, dash and label, in UML notation, and
    nothing in it can be moved by the reader.

    Two layouts:
    - SEQUENCE — participants are columns in the order given, messages are
      rows in the order given. Column spacing grows until every message label
      fits between its two lifelines; activations are derived from sync calls
      and their returns; fragments (alt/opt/loop/par/break/critical) frame the
      lifelines their messages touch.
    - GRID — every other type. Each element sits in its `at: [col, row]`; a
      column is as wide as its widest element and a row as tall as its
      tallest. Relations are straight lines clipped at each shape's outline,
      with the UML end (triangle, diamond, open arrow) at the right end.

    `renderUml(diagram, measure)` is pure — it returns the SVG markup and its
    natural size — so the editor's preview, the reader and a node script can
    all call it. The figure gets two buttons: "Tela cheia" and "Reproduzir
    animação" (the editor's preview a third one, "Código", which opens the
    block's JSON).

    It is drawn still and BUILDS once, in reading order, the first time the
    reader scrolls to it — see MOTION. (The animated "cenas" this replaced
    were retired on 2026-12-03: two engines for one job.)

    An element bound to a catalog solution (`"solution": "<slug>"`) whose
    solution has a logo wears it as a badge straddling its top-left corner.
    The logos are NOT part of the diagram: the reader is handed them beside it
    (`data-ak-uml-logos`, resolved per render by GitbookRenderer) and the
    editor's block by the server check, as `{slug: url}`.
--------------------------------------------------*/

const FONT = {size: 12.5, weight: 400}
const BOLD = {size: 13, weight: 600}
const SMALL = {size: 11.5, weight: 400}
const LINE = 16

const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
const r1 = (v) => Math.round(v * 10) / 10

/* ------------------------------------------------------------- measure -- */

let canvas = null

/** Text width in px, measured with the page's font where there is a DOM. */
export function measurer(fontFamily) {
    if (typeof document === 'undefined') {
        // A rough average for Inter — only scripts outside a browser use it.
        return (text, spec) => String(text).length * spec.size * (spec.weight >= 600 ? 0.6 : 0.55)
    }

    canvas ??= document.createElement('canvas')
    const ctx = canvas.getContext('2d')

    return (text, spec) => {
        ctx.font = `${spec.weight} ${spec.size}px ${fontFamily}`

        return ctx.measureText(String(text)).width
    }
}

/** Greedy word wrap to `width`. */
function wrap(text, spec, width, measure) {
    const words = String(text || '').split(/\s+/).filter(Boolean)
    const lines = []
    let line = ''

    for (const word of words) {
        const next = line ? `${line} ${word}` : word
        if (line && measure(next, spec) > width) {
            lines.push(line)
            line = word
        } else {
            line = next
        }
    }
    if (line) lines.push(line)

    return lines.length ? lines : ['']
}

/* ---------------------------------------------------------- primitives -- */

/*
 * Each figure carries its own gradients, under ids unique to it, and the
 * rules that use them are scoped to its own <svg id>. A page with two
 * diagrams used to declare `uml-fill` twice; every `url(#uml-fill)` then
 * resolved to the FIRST one, and when that figure sat in a hidden tab Chrome
 * painted every other diagram's boxes with no fill at all. The classes
 * without an id stay global: they are the same rule in every figure.
 */
let figures = 0

const figureStyle = (uid) => `<style>
.uml-line{fill:none;stroke:#3f3f46;stroke-width:1.2}
.uml-dash{stroke-dasharray:6 4}
.uml-life{fill:none;stroke:#71717a;stroke-width:1;stroke-dasharray:5 4}
.uml-box{stroke:#3f3f46;stroke-width:1.2}
.uml-head{stroke:#3f3f46;stroke-width:1.2}
.uml-plain{fill:#ffffff;stroke:#3f3f46;stroke-width:1.2}
.uml-bar{fill:#f4f4f5;stroke:#3f3f46;stroke-width:1}
.uml-ink{fill:#27272a;stroke:#27272a}
.uml-note{stroke:#7aa2d6;stroke-width:1.1}
.uml-frame{fill:none;stroke:#52525b;stroke-width:1.1}
.uml-tag{fill:#f4f4f5;stroke:#52525b;stroke-width:1.1}
.uml-group{fill:#fafafa;fill-opacity:.55;stroke:#71717a;stroke-width:1.1}
.uml-t{fill:#18181b;font-size:${FONT.size}px}
.uml-b{fill:#18181b;font-size:${BOLD.size}px;font-weight:600}
.uml-s{fill:#3f3f46;font-size:${SMALL.size}px}
.uml-halo{paint-order:stroke;stroke:#ffffff;stroke-width:4px;stroke-linejoin:round}
.uml-i{font-style:italic}
.uml-u{text-decoration:underline}
.uml-logo{fill:#ffffff;stroke:#d4d4d8;stroke-width:1}
.uml-choice{stroke:#5b4bb7;stroke-width:1.2}
#${uid} .uml-box{fill:url(#${uid}-fill)}
#${uid} .uml-choice{fill:url(#${uid}-choice)}
#${uid} .uml-head{fill:url(#${uid}-head)}
#${uid} .uml-note{fill:url(#${uid}-note)}
</style>
<defs>
<linearGradient id="${uid}-fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#ececef"/></linearGradient>
<linearGradient id="${uid}-head" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f4f4f5"/><stop offset="1" stop-color="#d9d9de"/></linearGradient>
<linearGradient id="${uid}-choice" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#f3f0ff"/><stop offset="1" stop-color="#d9d2fb"/></linearGradient>
<linearGradient id="${uid}-note" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#ffffff"/><stop offset="1" stop-color="#e4f0fd"/></linearGradient>
</defs>`

/*
 * The animation: the diagram BUILDS once, in reading order — a sequence's
 * participants, then each message, note and frame as it happens; a structural
 * diagram's frames, then its elements row by row, each relation right after
 * the later of its two ends. Every piece is a `<g class="ua ua-{n}">`, n its
 * beat, and nothing moves unless the SVG carries `.is-playing`: a diagram that
 * is never played (the editor's preview while somebody types, reduced motion,
 * print) is the still picture it always was.
 *
 * It plays ONCE and stays under five seconds whatever the diagram's size (the
 * step shrinks to fit MOTION.total), which is what lets it start on its own
 * without a pause button — WCAG 2.2.2 asks for one past five seconds. The
 * "Reproduzir animação" button plays it again. A fade and a short rise, no
 * more: a UML diagram is read, not watched, and anything louder would compete
 * with the notation.
 *
 * One piece GROWS instead of fading in: a sequence's activation bar
 * (`<g class="ub ub-{k}">`) extends down its lifeline from the message that
 * opened it until the one that closes it lands, so the bar reads as time
 * passing on that participant. Its own delay and duration, per bar.
 */
const MOTION = {total: 4, step: 0.3, rise: 0.5}

const cue = (beat, markup) => `<g class="ua ua-${beat}">${markup}</g>`

const motionStep = (beats) => (beats ? Math.min(MOTION.step, MOTION.total / beats) : 0)

const seconds = (value) => `${Math.round(value * 100) / 100}s`

/** @param {{from: number, to: number}[]} grows each activation bar's opening and closing beat */
const motionStyle = (uid, beats, grows = []) => {
    const step = motionStep(beats)
    const delays = Array.from({length: beats}, (_, k) => `#${uid}.is-playing .ua-${k + 1}{animation-delay:${seconds((k + 1) * step)}}`)
    // From its opening message until its closing one has landed (that one's
    // delay + its rise), so the bar meets the return arrow as it arrives.
    const bars = grows.map(({from, to}, k) => {
        const start = from * step

        return `#${uid}.is-playing .ub-${k}{animation-delay:${seconds(start)};animation-duration:${seconds(Math.max(MOTION.rise, to * step + MOTION.rise - start))}}`
    })
    const still = `#${uid} .ua,#${uid} .ub{animation:none!important;opacity:1!important;transform:none!important}`

    return '<style>'
        + '@keyframes ak-uml-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}'
        + '@keyframes ak-uml-grow{from{transform:scaleY(0)}to{transform:scaleY(1)}}'
        + `#${uid}.is-waiting .ua,#${uid}.is-waiting .ub{opacity:0}`
        + `#${uid}.is-playing .ua{animation:ak-uml-in ${MOTION.rise}s cubic-bezier(.2,.7,.3,1) both}`
        // Grows from its top edge: the box of its own geometry, not the SVG's.
        + `#${uid} .ub{transform-box:fill-box;transform-origin:50% 0}`
        + `#${uid}.is-playing .ub{animation-name:ak-uml-grow;animation-timing-function:linear;animation-fill-mode:both}`
        + delays.join('')
        + bars.join('')
        + `@media (prefers-reduced-motion:reduce){${still}}`
        + `@media print{${still}}`
        + '</style>'
}

/*
 * A solution's logo, as a badge CENTRED on an element's corner: half of it
 * outside the outline, so the name (centred, and at least 13 px below the top
 * edge in every bound kind) is never covered. 24 px stays legible when the
 * figure shrinks to the column, and is a corner, not a second element.
 */
const BADGE = 24

function badge(url, x, y) {
    if (!url) return ''
    const h = BADGE / 2
    // The frame is only there to keep a logo legible on a busy line: most
    // thumbnails carry their own margin, so this one stays thin.
    const pad = 1

    return `<g class="uml-badge"><rect x="${r1(x - h)}" y="${r1(y - h)}" width="${BADGE}" height="${BADGE}" rx="6" class="uml-logo"/>`
        + `<image href="${esc(url)}" x="${r1(x - h + pad)}" y="${r1(y - h + pad)}" width="${BADGE - 2 * pad}" height="${BADGE - 2 * pad}" preserveAspectRatio="xMidYMid meet"/></g>`
}

function text(x, y, value, cls = 'uml-t', anchor = 'middle', extra = '') {
    return `<text x="${r1(x)}" y="${r1(y)}" text-anchor="${anchor}" dominant-baseline="middle" class="${cls}"${extra}>${esc(value)}</text>`
}

function line(x1, y1, x2, y2, cls = 'uml-line') {
    return `<path d="M${r1(x1)} ${r1(y1)}L${r1(x2)} ${r1(y2)}" class="${cls}"/>`
}

/** An arrow end at (x, y) pointing along the unit vector (ux, uy). */
function arrowEnd(kind, x, y, ux, uy) {
    const px = -uy
    const py = ux
    const at = (along, across) => `${r1(x - ux * along + px * across)} ${r1(y - uy * along + py * across)}`

    switch (kind) {
        case 'filled':
            return `<path d="M${at(0, 0)}L${at(11, 4.5)}L${at(11, -4.5)}Z" class="uml-ink"/>`
        case 'open':
            return `<path d="M${at(11, 5.5)}L${at(0, 0)}L${at(11, -5.5)}" class="uml-line"/>`
        case 'triangle':
            return `<path d="M${at(0, 0)}L${at(14, 7.5)}L${at(14, -7.5)}Z" class="uml-plain"/>`
        case 'diamond':
        case 'hollow-diamond':
            return `<path d="M${at(0, 0)}L${at(9, 5)}L${at(18, 0)}L${at(9, -5)}Z" class="${kind === 'diamond' ? 'uml-ink' : 'uml-plain'}"/>`
        case 'dot':
            return `<circle cx="${r1(x)}" cy="${r1(y)}" r="5" class="uml-ink"/>`
        case 'square':
            return `<rect x="${r1(x - 5)}" y="${r1(y - 5)}" width="10" height="10" class="uml-plain"/>`
        default:
            return ''
    }
}

/** A note: a rectangle with its top-right corner folded. */
function noteShape(x, y, w, h) {
    const f = 10

    return `<path d="M${r1(x)} ${r1(y)}H${r1(x + w - f)}L${r1(x + w)} ${r1(y + f)}V${r1(y + h)}H${r1(x)}Z" class="uml-note"/>`
        + `<path d="M${r1(x + w - f)} ${r1(y)}V${r1(y + f)}H${r1(x + w)}" class="uml-note" fill="none"/>`
}

/** The pentagon tag in the top-left corner of a frame ("alt", "ref", "loop"…). */
function frameTag(x, y, label, measure, indent = 0) {
    const w = measure(label, BOLD) + 18 + indent

    return {
        width: w,
        svg: `<path d="M${r1(x)} ${r1(y)}H${r1(x + w)}V${r1(y + 13)}L${r1(x + w - 7)} ${r1(y + 20)}H${r1(x)}Z" class="uml-tag"/>`
            + text(x + 7 + indent, y + 10.5, label, 'uml-b', 'start'),
    }
}

function stickFigure(cx, top, h = 40) {
    const head = h * 0.18
    const neck = top + head * 2
    const hip = top + h * 0.62

    return `<circle cx="${r1(cx)}" cy="${r1(top + head)}" r="${r1(head)}" class="uml-plain"/>`
        + `<path d="M${r1(cx)} ${r1(neck)}V${r1(hip)}M${r1(cx - h * 0.3)} ${r1(neck + h * 0.12)}H${r1(cx + h * 0.3)}`
        + `M${r1(cx - h * 0.25)} ${r1(top + h)}L${r1(cx)} ${r1(hip)}L${r1(cx + h * 0.25)} ${r1(top + h)}" class="uml-line"/>`
}

function cylinder(x, y, w, h) {
    const ry = Math.min(8, h / 6)

    return `<path d="M${r1(x)} ${r1(y + ry)}V${r1(y + h - ry)}A${r1(w / 2)} ${r1(ry)} 0 0 0 ${r1(x + w)} ${r1(y + h - ry)}V${r1(y + ry)}`
        + `A${r1(w / 2)} ${r1(ry)} 0 0 0 ${r1(x)} ${r1(y + ry)}Z" class="uml-box"/>`
        + `<path d="M${r1(x)} ${r1(y + ry)}A${r1(w / 2)} ${r1(ry)} 0 0 0 ${r1(x + w)} ${r1(y + ry)}" class="uml-line"/>`
}

/** The component icon: the two small tabs on a component's left edge. */
function componentTabs(x, y, h) {
    return `<rect x="${r1(x - 6)}" y="${r1(y + h * 0.22)}" width="12" height="7" class="uml-plain"/>`
        + `<rect x="${r1(x - 6)}" y="${r1(y + h * 0.22 + 12)}" width="12" height="7" class="uml-plain"/>`
}

/* ------------------------------------------------------------ sequence -- */

const SEQ = {
    margin: 20,
    headH: 40,
    gapMin: 36,
    row: 36,
    selfRow: 46,
    fragHead: 30,
    fragEnd: 14,
    operand: 30,
    bar: 10,
}

/** Participant head size. */
function headSize(p, measure) {
    const label = measure(p.label, BOLD)

    switch (p.kind) {
        case 'actor':
        case 'boundary':
        case 'control':
        case 'entity':
            return {w: Math.max(label + 12, 70), h: 40 + LINE + 4, labelBelow: true}
        case 'database':
            return {w: Math.max(label + 26, 80), h: SEQ.headH + 8}
        default:
            return {w: Math.max(label + 26, 80), h: SEQ.headH}
    }
}

function drawHead(p, cx, top, size) {
    return drawHeadShape(p, cx, top, size) + badge(p._logo, cx - size.w / 2, top)
}

function drawHeadShape(p, cx, top, size) {
    const {w, h} = size
    const icon = top + 2

    switch (p.kind) {
        case 'actor':
            return stickFigure(cx, icon, 36) + text(cx, top + h - 8, p.label, 'uml-b')
        case 'boundary':
            return `<circle cx="${r1(cx + 6)}" cy="${r1(icon + 18)}" r="15" class="uml-box"/>`
                + line(cx - 17, icon + 3, cx - 17, icon + 33) + line(cx - 17, icon + 18, cx - 9, icon + 18)
                + text(cx, top + h - 8, p.label, 'uml-b')
        case 'control':
            return `<circle cx="${r1(cx)}" cy="${r1(icon + 19)}" r="15" class="uml-box"/>`
                + `<path d="M${r1(cx + 4)} ${r1(icon - 1)}L${r1(cx - 3)} ${r1(icon + 4)}L${r1(cx + 4)} ${r1(icon + 9)}" class="uml-line"/>`
                + text(cx, top + h - 8, p.label, 'uml-b')
        case 'entity':
            return `<circle cx="${r1(cx)}" cy="${r1(icon + 17)}" r="15" class="uml-box"/>`
                + line(cx - 17, icon + 33, cx + 17, icon + 33)
                + text(cx, top + h - 8, p.label, 'uml-b')
        case 'database':
            return cylinder(cx - w / 2, top, w, h) + text(cx, top + h / 2 + 4, p.label, 'uml-b')
        case 'component':
            return `<rect x="${r1(cx - w / 2)}" y="${r1(top)}" width="${r1(w)}" height="${h}" class="uml-box"/>`
                + componentTabs(cx - w / 2, top, h) + text(cx + 4, top + h / 2, p.label, 'uml-b')
        default:
            return `<rect x="${r1(cx - w / 2)}" y="${r1(top)}" width="${r1(w)}" height="${h}" class="uml-box"/>`
                + text(cx, top + h / 2, p.label, 'uml-b')
    }
}

/** Every participant a list of items touches, fragments included. */
function touched(items, into = new Set()) {
    for (const item of items || []) {
        if (item.fragment) item.operands.forEach((o) => touched(o.messages, into))
        else if (item.over) item.over.forEach((id) => into.add(id))
        else {
            if (item.from) into.add(item.from)
            if (item.to) into.add(item.to)
        }
    }

    return into
}

function renderSequence(d, measure) {
    const parts = d.participants || []
    const index = new Map(parts.map((p, i) => [p.id, i]))
    const sizes = parts.map((p) => headSize(p, measure))
    const n = parts.length

    // Number the messages in reading order when asked to.
    let counter = 0
    const label = (m) => {
        if (m.kind === 'create' && !m.label) return '«create»'
        if (m.kind === 'destroy' && !m.label) return '«destroy»'
        const base = m.label || ''
        if (!d.numbered) return base
        counter++

        return base ? `${counter}: ${base}` : `${counter}`
    }

    // Collect messages flat (with their label) to size the columns.
    const flat = []
    const collect = (items) => (items || []).forEach((item) => {
        if (item.fragment) item.operands.forEach((o) => collect(o.messages))
        else if (!item.over && item.divider === undefined) {
            item._label = label(item)
            flat.push(item)
        }
    })
    collect(d.messages)

    // Column spacing: centre-to-centre gaps that fit every label.
    const gaps = Array.from({length: Math.max(0, n - 1)}, (_, i) => sizes[i].w / 2 + sizes[i + 1].w / 2 + SEQ.gapMin)
    const spans = flat
        .filter((m) => m.from && m.to && m.from !== m.to)
        .map((m) => {
            const a = index.get(m.from)
            const b = index.get(m.to)

            return {lo: Math.min(a, b), hi: Math.max(a, b), need: measure(m._label, FONT) + 34}
        })
        .sort((x, y) => (x.hi - x.lo) - (y.hi - y.lo))
    for (const {lo, hi, need} of spans) {
        let have = 0
        for (let i = lo; i < hi; i++) have += gaps[i]
        if (have < need) for (let i = lo; i < hi; i++) gaps[i] += (need - have) / (hi - lo)
    }
    // A self message's label hangs to the right of its lifeline.
    let rightRoom = 0
    flat.filter((m) => m.from && m.from === m.to).forEach((m) => {
        const i = index.get(m.from)
        const need = measure(m._label, FONT) + 56
        if (i < n - 1) gaps[i] = Math.max(gaps[i], need + sizes[i + 1].w / 2 * 0)
        else rightRoom = Math.max(rightRoom, need - sizes[i].w / 2)
    })
    // Notes over one participant: their width shares the column's room.
    const hasFound = flat.some((m) => !m.from)
    const hasLost = flat.some((m) => !m.to)

    const left = SEQ.margin + (hasFound ? 90 : 0)
    const xs = []
    let x = left + sizes[0].w / 2
    for (let i = 0; i < n; i++) {
        xs.push(x)
        x += gaps[i] ?? 0
    }
    let width = xs[n - 1] + sizes[n - 1].w / 2 + SEQ.margin + Math.max(rightRoom, 0) + (hasLost ? 90 : 0)

    const created = new Map()
    flat.filter((m) => m.kind === 'create').forEach((m) => created.set(m.to, true))
    const headTop = SEQ.margin
    const headBottom = headTop + Math.max(...parts.map((p, i) => (created.has(p.id) ? 0 : sizes[i].h)))

    const back = []   // fragments, notes: behind the lifelines' activations
    const front = []  // messages, heads drawn late
    const bars = []
    // The animation's clock (see MOTION): 0 is the participants, and every
    // item of the conversation takes the next beat in reading order.
    let beat = 0
    const createdAt = new Map()
    const lifeEnd = new Map()
    const lifeStart = new Map(parts.map((p, i) => [p.id, headTop + sizes[i].h]))
    const stacks = new Map(parts.map((p) => [p.id, []]))
    // Where each lifeline was last used: an activation nobody returns from
    // ends there, rather than running to the bottom of the diagram.
    const lastSeen = new Map()
    // ...and at which beat, which is where such a bar stops growing.
    const lastBeat = new Map()
    // How far notes, frames and found/lost messages reach past the lifelines:
    // the drawing is shifted and widened to hold them, never clipped.
    let lo = Infinity
    let hi = -Infinity
    const reach = (a, b) => { lo = Math.min(lo, a, b); hi = Math.max(hi, a, b) }
    const seen = (id, at) => {
        if (!id) return
        lastSeen.set(id, at)
        lastBeat.set(id, beat)
    }
    let y = headBottom + 24

    const depthOf = (id) => stacks.get(id)?.length || 0
    // An activation starts growing with the message that opened it and stops
    // with the one that closes it (`to`, the current beat by default).
    const open = (id, at) => stacks.get(id).push({y: at, beat})
    const close = (id, at, to = beat) => {
        const start = stacks.get(id).pop()
        if (start !== undefined) bars.push({id, y1: start.y, y2: Math.max(at, start.y + 12), depth: stacks.get(id).length, from: start.beat, to})
    }
    // Where a message leaves or reaches a lifeline: the edge of the bar.
    const edge = (id, toward) => xs[index.get(id)] + Math.sign(toward) * (depthOf(id) ? SEQ.bar / 2 + (depthOf(id) - 1) * 5 : 0)

    const drawMessage = (m) => {
        const text1 = m._label
        seen(m.from, y)
        seen(m.to, y)
        if (m.from && m.from === m.to) {
            const cx = xs[index.get(m.from)]
            const x0 = cx + (depthOf(m.from) ? SEQ.bar / 2 : 0)
            const y0 = y - 8
            if (m.kind === 'sync') open(m.from, y0 + 16)
            const x1 = cx + (depthOf(m.from) ? SEQ.bar / 2 + 5 * (depthOf(m.from) - 1) : 0)
            front.push(cue(beat, `<path d="M${r1(x0)} ${r1(y0)}H${r1(x0 + 34)}V${r1(y0 + 20)}H${r1(x1 + 1)}" class="uml-line${m.kind === 'return' ? ' uml-dash' : ''}"/>`
                + arrowEnd(m.kind === 'sync' ? 'filled' : 'open', x1, y0 + 20, -1, 0)
                + text(x0 + 6, y0 - 9, text1, 'uml-t uml-halo', 'start')))
            if (m.kind === 'sync') close(m.from, y0 + 30)
            y += SEQ.selfRow

            return
        }

        if (m.kind === 'create') {
            const i = index.get(m.to)
            const top = sizes[i].labelBelow ? y - 20 : y - sizes[i].h / 2
            lifeStart.set(m.to, top + sizes[i].h)
            createdAt.set(m.to, beat)
            front.push(cue(beat, drawHead(parts[i], xs[i], top, sizes[i])))
        }

        const fromX = m.from ? xs[index.get(m.from)] : null
        const toX = m.to ? xs[index.get(m.to)] : null
        const dir = fromX !== null && toX !== null ? Math.sign(toX - fromX) : (fromX === null ? 1 : 1)
        if (m.kind === 'sync' && m.from && !depthOf(m.from) && !['actor'].includes(parts[index.get(m.from)].kind)) open(m.from, y - 4)

        let x0 = m.from ? edge(m.from, dir) : toX - 90
        let x1
        if (!m.to) x1 = fromX + 90
        else if (m.kind === 'create') x1 = toX - dir * sizes[index.get(m.to)].w / 2
        else x1 = toX - dir * (depthOf(m.to) + (m.kind === 'sync' ? 1 : 0) ? SEQ.bar / 2 : 0)

        if (m.kind === 'return' && m.from) {
            close(m.from, y)
            x0 = xs[index.get(m.from)] + (depthOf(m.from) ? -dir * 0 + dir * SEQ.bar / 2 : 0) * 0 + dir * SEQ.bar / 2 * (depthOf(m.from) ? 1 : 0)
        }

        const dashed = m.kind === 'return' || m.kind === 'create'
        const head = m.kind === 'sync' ? 'filled' : 'open'
        reach(x0 - 6, x1 + 6)
        reach((x0 + x1) / 2 - measure(text1, FONT) / 2, (x0 + x1) / 2 + measure(text1, FONT) / 2)
        front.push(cue(beat, line(x0, y, x1, y, `uml-line${dashed ? ' uml-dash' : ''}`)
            + arrowEnd(head, x1, y, Math.sign(x1 - x0) || 1, 0)
            // No `from` is a found message (a dot) or one from a GATE on the
            // frame (a small square); no `to`, a lost one or one to a gate.
            + (m.from ? '' : arrowEnd(m.gate ? 'square' : 'dot', x0, y, 1, 0))
            + (m.to ? '' : arrowEnd(m.gate ? 'square' : 'dot', x1 + 5 * Math.sign(x1 - x0), y, 1, 0))
            + text((x0 + x1) / 2, y - 9, text1, 'uml-t uml-halo')))

        if (m.kind === 'sync' && m.to) open(m.to, y)
        if (m.kind === 'destroy' && m.to) {
            const cx = xs[index.get(m.to)]
            while (depthOf(m.to)) close(m.to, y)
            lifeEnd.set(m.to, y)
            front.push(cue(beat, `<path d="M${r1(cx - 9)} ${r1(y - 9)}l18 18M${r1(cx + 9)} ${r1(y - 9)}l-18 18" class="uml-line" stroke-width="2"/>`))
        }
        y += m.kind === 'create' ? Math.max(SEQ.row, sizes[index.get(m.to)].h + 12) : SEQ.row
    }

    const span = (ids, pad) => {
        const cols = [...ids].map((id) => index.get(id)).filter((i) => i !== undefined)
        const lo = cols.length ? Math.min(...cols) : 0
        const hi = cols.length ? Math.max(...cols) : n - 1

        return [xs[lo] - Math.max(sizes[lo].w / 2, 50) + 6 - pad, xs[hi] + Math.max(sizes[hi].w / 2, 50) - 6 + pad]
    }

    const walk = (items, depth) => {
        for (const item of items || []) {
            beat++
            if (item.fragment) {
                // The frame appears just before the first of its messages.
                const frameBeat = beat
                const [fx1, fx2] = span(touched(item.operands.flatMap((o) => o.messages)), 14 - depth * 6)
                const top = y - 8
                reach(fx1, fx2)
                const tag = frameTag(fx1, top, item.fragment, measure)
                const pieces = []
                y += SEQ.fragHead
                const guards = []
                item.operands.forEach((operand, k) => {
                    if (k > 0) {
                        const sep = y - 14
                        pieces.push(line(fx1, sep, fx2, sep, 'uml-frame uml-dash'))
                        if (operand.label) guards.push(text(fx1 + 10, sep + 12, operand.label, 'uml-t uml-i uml-halo', 'start'))
                        y += SEQ.operand
                    } else if (operand.label) {
                        guards.push(text(fx1 + tag.width + 8, top + 10.5, operand.label, 'uml-t uml-i uml-halo', 'start'))
                    }
                    walk(operand.messages, depth + 1)
                })
                const end = y - 12
                back.push(cue(frameBeat, `<rect x="${r1(fx1)}" y="${r1(top)}" width="${r1(fx2 - fx1)}" height="${r1(end - top)}" class="uml-frame"/>` + tag.svg + pieces.join('')))
                if (guards.length) front.push(cue(frameBeat, guards.join('')))
                y = end + 22
            } else if (item.ref !== undefined) {
                const [fx1, fx2] = span(new Set(item.over), 8)
                reach(fx1, fx2)
                const tag = frameTag(fx1, y - 8, 'ref', measure)
                item.over.forEach((id) => seen(id, y + 36))
                front.push(cue(beat, `<rect x="${r1(fx1)}" y="${r1(y - 8)}" width="${r1(fx2 - fx1)}" height="44" class="uml-plain"/>` + tag.svg
                    + text((fx1 + fx2) / 2 + tag.width / 2, y + 20, item.ref, 'uml-b')))
                y += 52
            } else if (item.state !== undefined) {
                // A state invariant on one lifeline, a continuation across several.
                const ids = item.over
                const w = measure(item.state, FONT) + 28
                const c = xs[index.get(ids[0])]
                const [sx1, sx2] = ids.length > 1 ? span(new Set(ids), 0) : [c - w / 2, c + w / 2]
                reach(sx1, sx2)
                ids.forEach((id) => seen(id, y + 20))
                front.push(cue(beat, `<rect x="${r1(sx1)}" y="${r1(y - 8)}" width="${r1(sx2 - sx1)}" height="28" rx="14" class="uml-box"/>`
                    + text((sx1 + sx2) / 2, y + 6, item.state, 'uml-t')))
                y += 38
            } else if (item.note !== undefined) {
                const ids = item.over
                const [sx1, sx2] = ids.length > 1 ? span(new Set(ids), 0) : [xs[index.get(ids[0])] - 80, xs[index.get(ids[0])] + 80]
                reach(sx1, sx2)
                const lines = wrap(item.note, FONT, sx2 - sx1 - 22, measure)
                const h = lines.length * LINE + 14
                ids.forEach((id) => seen(id, y + h))
                front.push(cue(beat, noteShape(sx1, y - 8, sx2 - sx1, h)
                    + lines.map((l, k) => text(sx1 + 9, y + 7 + k * LINE, l, 'uml-t', 'start')).join('')))
                y += h + 10
            } else if (item.divider !== undefined) {
                front.push({divider: item.divider, y, beat})
                y += 30
            } else {
                drawMessage(item)
            }
        }
    }
    walk(d.messages, 0)
    for (const p of parts) while (depthOf(p.id)) close(p.id, (lastSeen.get(p.id) ?? y) + 14, lastBeat.get(p.id) ?? beat)

    const bottom = y + 6
    const svg = []
    const shift = Number.isFinite(lo) ? Math.max(0, SEQ.margin - lo) : 0
    width = Math.max(width, Number.isFinite(hi) ? hi + SEQ.margin : 0)

    // Lifelines, then the heads that start at the top.
    // A participant created by a message appears with it, lifeline included.
    parts.forEach((p, i) => {
        svg.push(cue(createdAt.get(p.id) ?? 0, line(xs[i], lifeStart.get(p.id), xs[i], lifeEnd.get(p.id) ?? bottom, 'uml-life')))
        if (!created.has(p.id)) svg.push(cue(0, drawHead(p, xs[i], headTop, sizes[i])))
    })
    svg.push(...back)
    bars.forEach((b, k) => {
        const cx = xs[index.get(b.id)] + b.depth * 5
        svg.push(`<g class="ub ub-${k}"><rect x="${r1(cx - SEQ.bar / 2)}" y="${r1(b.y1)}" width="${SEQ.bar}" height="${r1(b.y2 - b.y1)}" class="uml-bar"/></g>`)
    })
    front.forEach((piece) => {
        if (typeof piece === 'string') svg.push(piece)
        else {
            const w = measure(piece.divider, FONT) + 20
            const mid = (width - shift) / 2
            svg.push(cue(piece.beat, line(SEQ.margin - shift, piece.y, width - SEQ.margin, piece.y, 'uml-frame uml-dash')
                + `<rect x="${r1(mid - w / 2)}" y="${r1(piece.y - 10)}" width="${r1(w)}" height="20" rx="10" class="uml-plain"/>`
                + text(mid, piece.y, piece.divider, 'uml-t')))
        }
    })

    return {
        beats: beat,
        grows: bars.map(({from, to}) => ({from, to})),
        width: Math.ceil(width + shift),
        height: Math.ceil(bottom + SEQ.margin),
        body: shift ? `<g transform="translate(${r1(shift)} 0)">${svg.join('')}</g>` : svg.join(''),
    }
}

/* ---------------------------------------------------------------- grid -- */

const GRID = {margin: 24, gapX: 96, gapY: 84, pad: 10, groupPad: 18, groupStep: 14, groupLabel: 22}

const STEREOTYPE = {interface: 'interface', enum: 'enumeration', artifact: 'artifact'}

const COMPARTMENT_KINDS = ['class', 'abstract', 'interface', 'enum', 'object']

/** How wide a decision's question may run over the diamond before it wraps. */
const DECISION_LABEL = 150

/** A time event's hourglass. */
const TIME = {w: 20, h: 24}

/** An element's box, its pieces of text, and how to clip a line at its outline. */
function sizeNode(node, measure) {
    const stereo = node.stereotype || STEREOTYPE[node.kind] || ''
    const name = node.name || ''

    if (COMPARTMENT_KINDS.includes(node.kind)) {
        const attrs = node.attributes || []
        const ops = node.operations || []
        const widths = [measure(name, BOLD), stereo ? measure(`«${stereo}»`, FONT) : 0, ...attrs.map((a) => measure(a, FONT)), ...ops.map((o) => measure(o, FONT))]
        const w = Math.max(110, Math.max(...widths) + 2 * GRID.pad + 4)
        const head = (stereo ? LINE : 0) + 26
        const compartments = node.kind === 'enum' || node.kind === 'object'
            ? (attrs.length ? [attrs] : [])
            : (attrs.length || ops.length || node.kind === 'interface' ? [attrs, ops] : [])
        const h = head + compartments.reduce((sum, c) => sum + Math.max(12, c.length * LINE + 8), 0)

        return {w, h, shape: 'rect', head, compartments, stereo, template: node.template || ''}
    }

    const wrapped = (max, spec = BOLD) => wrap(name, spec, max, measure)

    switch (node.kind) {
        case 'actor': {
            const w = Math.max(56, measure(name, BOLD) + 8, stereo ? measure(`«${stereo}»`, FONT) + 8 : 0)

            return {w, h: 46 + LINE + 2 + (stereo ? LINE : 0), shape: 'rect', stereo}
        }
        case 'usecase': {
            const lines = wrapped(150)
            const tw = Math.max(...lines.map((l) => measure(l, BOLD)), stereo ? measure(`«${stereo}»`, FONT) : 0)

            return {w: tw + 48, h: Math.max(46, (lines.length + (stereo ? 1 : 0)) * LINE + 24), shape: 'ellipse', lines, stereo}
        }
        case 'database': {
            const lines = wrapped(150)

            return {w: Math.max(86, Math.max(...lines.map((l) => measure(l, BOLD))) + 28), h: 46 + lines.length * LINE, shape: 'rect', lines, stereo}
        }
        case 'lollipop':
            return {
                w: Math.max(24, measure(name, FONT) + 6, stereo ? measure(`«${stereo}»`, FONT) + 6 : 0),
                h: 22 + LINE + 2 + (stereo ? LINE : 0),
                shape: 'circle',
                r: 10,
                stereo,
            }
        case 'note': {
            const lines = wrap(node.text || name, FONT, 190, measure)
            const widest = Math.max(...lines.map((l) => measure(l, FONT)), stereo ? measure(`«${stereo}»`, FONT) : 0)

            return {w: widest + 30, h: (lines.length + (stereo ? 1 : 0)) * LINE + 18, shape: 'rect', lines, stereo}
        }
        case 'text': {
            const lines = wrap(node.text || name, FONT, 220, measure)

            return {w: Math.max(...lines.map((l) => measure(l, FONT))) + 8, h: lines.length * LINE + 6, shape: 'rect', lines}
        }
        case 'port':
            return {w: 14, h: 14, shape: 'rect', stereo}
        case 'nary':
            return {w: 34, h: 34, shape: 'diamond'}
        case 'divider':
            return {w: 24, h: 110, shape: 'rect'}
        case 'decision': {
            // The question goes centred over the diamond, wrapped: beside it,
            // a long one ran under the next element of the row.
            const label = [stereo ? `«${stereo}»` : '', name].filter(Boolean).join(' ')
            const above = label ? wrap(label, FONT, DECISION_LABEL, measure) : []

            return {w: 40, h: 40, shape: 'diamond', stereo, above, aboveW: Math.max(0, ...above.map((l) => measure(l, FONT)))}
        }
        case 'initial':
            return {w: 20, h: 20, shape: 'circle', r: 10}
        case 'final':
            return {w: 24, h: 24, shape: 'circle', r: 12}
        case 'fork':
            return {w: Math.max(80, measure(name, FONT) + 20), h: 7, shape: 'rect'}
        case 'time':
            // The hourglass on top, the time expression under it.
            return {
                w: Math.max(TIME.w + 8, measure(name, FONT) + 6, stereo ? measure(`«${stereo}»`, FONT) + 6 : 0),
                h: TIME.h + 4 + LINE + 2 + (stereo ? LINE : 0),
                shape: 'glyph',
                gw: TIME.w,
                gh: TIME.h,
                stereo,
            }
        default: {
            // component, node, artifact, package, action, state
            const lines = wrapped(190)
            const tw = Math.max(...lines.map((l) => measure(l, BOLD)), stereo ? measure(`«${stereo}»`, FONT) : 0)
            const extra = node.kind === 'component' ? 34 : node.kind === 'artifact' ? 26 : node.kind === 'node' ? 12 : 0
            const attrs = node.kind === 'state' ? node.attributes || [] : []
            const aw = Math.max(0, ...attrs.map((a) => measure(a, FONT)))
            const top = node.kind === 'package' ? 14 : 0
            const h = top + Math.max(node.kind === 'action' ? 36 : 46, lines.length * LINE + (stereo ? LINE : 0) + 22)
                + (attrs.length ? attrs.length * LINE + 10 : 0)

            return {w: Math.max(node.kind === 'action' ? 70 : 100, Math.max(tw, aw) + 28 + extra), h, shape: 'rect', lines, stereo, attrs, top}
        }
    }
}

function drawNode(node, box, measure) {
    // A node's box starts 10 px down, under its 3D top.
    return drawNodeShape(node, box, measure) + badge(node._logo, box.x, box.y + (node.kind === 'node' ? 10 : 0))
}

function drawNodeShape(node, box, measure) {
    const {x, y, w, h} = box
    const cx = x + w / 2
    const cy = y + h / 2
    const s = box.size
    const out = []
    const stereoLine = (sy) => (s.stereo ? text(cx, sy, `«${s.stereo}»`, 'uml-t') : '')
    const nameLines = (lines, startY, cls = 'uml-b') => lines.map((l, k) => text(cx, startY + k * LINE, l, cls)).join('')

    if (COMPARTMENT_KINDS.includes(node.kind)) {
        out.push(`<rect x="${r1(x)}" y="${r1(y)}" width="${r1(w)}" height="${r1(s.head)}" class="uml-head"/>`)
        out.push(`<rect x="${r1(x)}" y="${r1(y)}" width="${r1(w)}" height="${r1(h)}" class="uml-line"/>`)
        out.push(stereoLine(y + 12))
        const nameCls = `uml-b${node.kind === 'abstract' ? ' uml-i' : ''}${node.kind === 'object' ? ' uml-u' : ''}`
        out.push(text(cx, y + s.head - 13, node.name, nameCls))
        let cy2 = y + s.head
        s.compartments.forEach((lines) => {
            out.push(line(x, cy2, x + w, cy2))
            lines.forEach((l, k) => out.push(text(x + GRID.pad, cy2 + 12 + k * LINE, l, 'uml-t', 'start')))
            cy2 += Math.max(12, lines.length * LINE + 8)
        })
        // A template class: its parameter in a dashed box over the top-right corner.
        if (s.template) {
            const tw = measure(s.template, SMALL) + 14
            out.push(`<rect x="${r1(x + w - tw + 6)}" y="${r1(y - 11)}" width="${r1(tw)}" height="20" class="uml-plain uml-dash"/>`
                + text(x + w - tw / 2 + 6, y - 1, s.template, 'uml-s'))
        }

        return out.join('')
    }

    switch (node.kind) {
        case 'actor':
            return stickFigure(cx, y, 42)
                + (s.stereo ? text(cx, y + h - 7 - LINE, `«${s.stereo}»`, 'uml-t') : '')
                + text(cx, y + h - 7, node.name, 'uml-b')
        case 'usecase': {
            const firstY = cy - ((s.lines.length + (s.stereo ? 1 : 0) - 1) * LINE) / 2

            return `<ellipse cx="${r1(cx)}" cy="${r1(cy)}" rx="${r1(w / 2)}" ry="${r1(h / 2)}" class="uml-box"/>`
                + stereoLine(firstY)
                + nameLines(s.lines, firstY + (s.stereo ? LINE : 0))
        }
        case 'database':
            return cylinder(x, y, w, h) + stereoLine(y + 24) + nameLines(s.lines, cy + 6 + (s.stereo ? 6 : 0) - ((s.lines.length - 1) * LINE) / 2)
        case 'lollipop':
            return `<circle cx="${r1(cx)}" cy="${r1(y + 10)}" r="10" class="uml-plain"/>`
                + (s.stereo ? text(cx, y + h - 7 - LINE, `«${s.stereo}»`, 'uml-t') : '')
                + text(cx, y + h - 7, node.name, 'uml-t')
        case 'note': {
            const lines = s.stereo ? [`«${s.stereo}»`, ...s.lines] : s.lines

            return noteShape(x, y, w, h) + lines.map((l, k) => text(x + 10, y + 16 + k * LINE, l, 'uml-t', 'start')).join('')
        }
        case 'text':
            return s.lines.map((l, k) => text(cx, y + 11 + k * LINE, l, 'uml-t')).join('')
        case 'port':
            return `<rect x="${r1(x)}" y="${r1(y)}" width="${w}" height="${h}" class="uml-plain"/>`
                + (node.name || s.stereo ? text(x + w + 6, cy, [s.stereo ? `«${s.stereo}»` : '', node.name || ''].filter(Boolean).join(' '), 'uml-t uml-halo', 'start') : '')
        case 'nary':
            return `<path d="M${r1(cx)} ${r1(y)}L${r1(x + w)} ${r1(cy)}L${r1(cx)} ${r1(y + h)}L${r1(x)} ${r1(cy)}Z" class="uml-plain"/>`
        case 'divider':
            return line(cx, y, cx, y + h, 'uml-line uml-dash')
                + (node.name ? text(cx, cy, `{${node.name}}`, 'uml-t uml-halo') : '')
        case 'decision':
            // The one tinted shape: a flow's questions stand out from its steps.
            return `<path d="M${r1(cx)} ${r1(y)}L${r1(x + w)} ${r1(cy)}L${r1(cx)} ${r1(y + h)}L${r1(x)} ${r1(cy)}Z" class="uml-choice"/>`
                + s.above.map((l, k) => text(cx, y - 8 - (s.above.length - 1 - k) * LINE, l, 'uml-t uml-halo')).join('')
        case 'time':
            return `<path d="M${r1(cx - TIME.w / 2)} ${r1(y)}H${r1(cx + TIME.w / 2)}L${r1(cx - TIME.w / 2)} ${r1(y + TIME.h)}H${r1(cx + TIME.w / 2)}Z" class="uml-box"/>`
                + (s.stereo ? text(cx, y + h - 7 - LINE, `«${s.stereo}»`, 'uml-t') : '')
                + text(cx, y + h - 7, node.name, 'uml-t')
        case 'initial':
            return `<circle cx="${r1(cx)}" cy="${r1(cy)}" r="10" class="uml-ink"/>`
        case 'final':
            return `<circle cx="${r1(cx)}" cy="${r1(cy)}" r="12" class="uml-plain"/><circle cx="${r1(cx)}" cy="${r1(cy)}" r="7.5" class="uml-ink"/>`
        case 'fork':
            return `<rect x="${r1(x)}" y="${r1(y)}" width="${r1(w)}" height="${h}" rx="2" class="uml-ink"/>`
                + (node.name ? text(x + w + 6, cy, node.name, 'uml-t', 'start') : '')
        default:
            break
    }

    // Boxes with a name: component, node, artifact, package, action, state.
    const top = s.top || 0
    const bodyY = y + top
    const bodyH = h - top
    if (node.kind === 'node') {
        out.push(`<path d="M${r1(x)} ${r1(y + 10)}L${r1(x + 10)} ${r1(y)}H${r1(x + w)}V${r1(y + h - 10)}L${r1(x + w - 10)} ${r1(y + h)}" class="uml-head"/>`)
        out.push(`<rect x="${r1(x)}" y="${r1(y + 10)}" width="${r1(w - 10)}" height="${r1(h - 10)}" class="uml-box"/>`)
        out.push(line(x + w - 10, y + 10, x + w, y))
    } else if (node.kind === 'package') {
        out.push(`<rect x="${r1(x)}" y="${r1(y)}" width="${r1(Math.min(w * 0.45, 70))}" height="${top + 1}" class="uml-head"/>`)
        out.push(`<rect x="${r1(x)}" y="${r1(bodyY)}" width="${r1(w)}" height="${r1(bodyH)}" class="uml-box"/>`)
    } else {
        const rx = node.kind === 'action' ? 14 : node.kind === 'state' ? 10 : 0
        out.push(`<rect x="${r1(x)}" y="${r1(y)}" width="${r1(w)}" height="${r1(h)}" rx="${rx}" class="uml-box"/>`)
    }
    if (node.kind === 'component') {
        out.push(`<rect x="${r1(x + w - 22)}" y="${r1(y + 7)}" width="14" height="16" class="uml-plain"/>`
            + `<rect x="${r1(x + w - 25)}" y="${r1(y + 10)}" width="7" height="3.5" class="uml-plain"/>`
            + `<rect x="${r1(x + w - 25)}" y="${r1(y + 16)}" width="7" height="3.5" class="uml-plain"/>`)
    }
    if (node.kind === 'artifact') {
        out.push(`<path d="M${r1(x + w - 22)} ${r1(y + 6)}h9l5 5v13h-14Z" class="uml-plain"/>`)
    }

    const attrsH = s.attrs.length ? s.attrs.length * LINE + 10 : 0
    const textH = s.lines.length * LINE + (s.stereo ? LINE : 0)
    const areaTop = (node.kind === 'node' ? y + 10 : bodyY)
    const areaH = (node.kind === 'node' ? h - 10 : bodyH) - attrsH
    const startY = areaTop + (areaH - textH) / 2 + LINE / 2
    const shift = node.kind === 'node' ? -5 : 0
    if (s.stereo) out.push(text(cx + shift, startY, `«${s.stereo}»`, 'uml-t'))
    out.push(s.lines.map((l, k) => text(cx + shift, startY + (s.stereo ? LINE : 0) + k * LINE, l, 'uml-b')).join(''))
    if (s.attrs.length) {
        const ay = areaTop + areaH
        out.push(line(x, ay, x + w, ay))
        s.attrs.forEach((a, k) => out.push(text(x + 10, ay + 13 + k * LINE, a, 'uml-t', 'start')))
    }

    return out.join('')
}

/** Does the segment cross the box, shrunk by a few pixels so a graze is not a crossing? */
function segmentHitsRect(x0, y0, x1, y1, box) {
    const inset = 4
    const left = box.x + inset
    const right = box.x + box.w - inset
    const top = box.y + inset
    const bottom = box.y + box.h - inset
    const dx = x1 - x0
    const dy = y1 - y0
    let low = 0
    let high = 1

    for (const [p, q] of [[-dx, x0 - left], [dx, right - x0], [-dy, y0 - top], [dy, bottom - y0]]) {
        if (p === 0) {
            if (q < 0) return false
            continue
        }
        const t = q / p
        if (p < 0) low = Math.max(low, t)
        else high = Math.min(high, t)
        if (low > high) return false
    }

    return true
}

/** The room a decision's question takes over the diamond. */
function aboveRect(box) {
    const lines = box.size.above.length

    return {x: box.x + box.w / 2 - box.size.aboveW / 2 - 3, y: box.y - 8 - (lines - 1) * LINE - LINE / 2 - 2, w: box.size.aboveW + 6, h: lines * LINE + 2}
}

/**
 * Where a relation aims: the middle of the SHAPE, which for a lollipop and a
 * time event is the symbol on top, not the box that also holds its name.
 */
function centre(box) {
    const cx = box.x + box.w / 2
    if (box.node.kind === 'lollipop') return [cx, box.y + 10]
    if (box.size.shape === 'glyph') return [cx, box.y + box.size.gh / 2]

    return [cx, box.y + box.h / 2]
}

/** Where the ray from a shape's centre toward (tx, ty) leaves its outline. */
function clip(box, tx, ty) {
    const [cx, cy] = centre(box)
    const dx = tx - cx
    const dy = ty - cy
    if (!dx && !dy) return [cx, cy]
    const s = box.size

    let t
    if (s.shape === 'circle') {
        t = (s.r + 1) / Math.hypot(dx, dy)
    } else if (s.shape === 'glyph') {
        t = Math.min(dx ? (s.gw / 2 + 2) / Math.abs(dx) : Infinity, dy ? (s.gh / 2 + 2) / Math.abs(dy) : Infinity)
        // A line leaving downward would cross the name under the symbol: it
        // starts under the name instead.
        const below = box.y + box.h - cy + 2
        const tBox = Math.min(dx ? (box.w / 2) / Math.abs(dx) : Infinity, dy > 0 ? below / dy : Infinity)
        if (dy > 0 && below / dy <= tBox) t = Math.max(t, below / dy)
    } else if (s.shape === 'ellipse') {
        t = 1 / Math.sqrt((dx * dx) / ((box.w / 2) ** 2) + (dy * dy) / ((box.h / 2) ** 2))
    } else if (s.shape === 'diamond') {
        t = 1 / (Math.abs(dx) / (box.w / 2) + Math.abs(dy) / (box.h / 2))
    } else {
        t = Math.min(dx ? (box.w / 2) / Math.abs(dx) : Infinity, dy ? (box.h / 2) / Math.abs(dy) : Infinity)
    }

    return [cx + dx * t, cy + dy * t]
}

const EDGE_STYLE = {
    association: {dash: false, to: ''},
    directed: {dash: false, to: 'open'},
    inheritance: {dash: false, to: 'triangle'},
    realization: {dash: true, to: 'triangle'},
    dependency: {dash: true, to: 'open'},
    composition: {dash: false, to: '', from: 'diamond'},
    aggregation: {dash: false, to: '', from: 'hollow-diamond'},
    flow: {dash: false, to: 'open'},
    include: {dash: true, to: 'open', stereo: 'include'},
    extend: {dash: true, to: 'open', stereo: 'extend'},
    note: {dash: true, to: ''},
    callout: {dash: false, to: 'dot'},
}

function renderGrid(d, measure) {
    const nodes = d.nodes || []
    const sizes = new Map(nodes.map((node) => [node.id, sizeNode(node, measure)]))
    const cols = Math.max(0, ...nodes.map((n) => n.at?.[0] ?? 0)) + 1
    const rows = Math.max(0, ...nodes.map((n) => n.at?.[1] ?? 0)) + 1
    const colW = Array(cols).fill(0)
    const rowH = Array(rows).fill(0)
    nodes.forEach((n) => {
        const [c, r] = n.at || [0, 0]
        colW[c] = Math.max(colW[c], sizes.get(n.id).w)
        rowH[r] = Math.max(rowH[r], sizes.get(n.id).h)
    })

    // How much room frames need around the grid: the deepest nesting.
    const groups = (d.groups || []).map((g) => ({...g, set: new Set(g.nodes)}))
    const inner = (g) => {
        const kids = groups.filter((o) => o !== g && o.set.size < g.set.size && [...o.set].every((id) => g.set.has(id)))

        return kids.length ? 1 + Math.max(...kids.map(inner)) : 0
    }
    groups.forEach((g) => (g.depth = inner(g)))
    const deepest = groups.length ? Math.max(...groups.map((g) => g.depth)) + 1 : 0
    const margin = GRID.margin + deepest * (GRID.groupPad + GRID.groupStep) + (deepest ? GRID.groupLabel : 0)

    const colX = []
    let acc = margin
    colW.forEach((w) => { colX.push(acc); acc += w + GRID.gapX })
    const rowY = []
    acc = margin
    rowH.forEach((h) => { rowY.push(acc); acc += h + GRID.gapY })

    const boxes = new Map(nodes.map((node) => {
        const s = sizes.get(node.id)
        const [c, r] = node.at || [0, 0]

        // A time event's hourglass sits on the row's middle line, like the
        // boxes it connects to; its name hangs below, into the gap.
        const y = s.shape === 'glyph' ? rowY[r] + (rowH[r] - s.gh) / 2 : rowY[r] + (rowH[r] - s.h) / 2

        return [node.id, {node, size: s, w: s.w, h: s.h, x: colX[c] + (colW[c] - s.w) / 2, y}]
    }))

    // The animation's order (see MOTION): the frames at 0, then the elements
    // row by row, left to right, on odd beats; a relation takes the even beat
    // right after the later of its two ends, so a line never lands on nothing.
    const reading = [...boxes.values()].sort((a, b) => (a.node.at?.[1] ?? 0) - (b.node.at?.[1] ?? 0) || (a.node.at?.[0] ?? 0) - (b.node.at?.[0] ?? 0))
    const beatOf = new Map(reading.map((box, k) => [box.node.id, 1 + 2 * k]))

    // The drawing's extent, grown by everything painted; the viewBox is
    // cropped to it afterwards, so frames and loops never cost dead margin.
    const svg = []
    let minX = Infinity
    let minY = Infinity
    let maxX = -Infinity
    let maxY = -Infinity
    const grow = (x, y) => {
        minX = Math.min(minX, x); minY = Math.min(minY, y)
        maxX = Math.max(maxX, x); maxY = Math.max(maxY, y)
    }
    boxes.forEach((b) => {
        grow(b.x, b.y)
        grow(b.x + b.w, b.y + b.h)
        if (b.node.kind === 'fork' && b.node.name) grow(b.x + b.w + 10 + measure(b.node.name, FONT), b.y - 10)
        if (b.node.kind === 'decision' && b.size.above.length) {
            const r = aboveRect(b)
            grow(r.x, r.y)
            grow(r.x + r.w, r.y + r.h)
        }
        if (b.node.kind === 'port' && (b.node.name || b.node.stereotype)) grow(b.x + b.w + 10 + measure(`«${b.node.stereotype || ''}» ${b.node.name || ''}`, FONT), b.y)
        if (b.size.template) grow(b.x + b.w + 8, b.y - 12)
        if (b.node._logo) grow(b.x - BADGE / 2, b.y - BADGE / 2)
    })

    // Frames, outermost first so an inner one paints over it.
    groups.sort((a, b) => b.depth - a.depth).forEach((g) => {
        const members = g.nodes.map((id) => boxes.get(id)).filter(Boolean)
        if (!members.length) return
        const pad = GRID.groupPad + g.depth * GRID.groupStep
        const x1 = Math.min(...members.map((b) => b.x)) - pad
        const x2 = Math.max(...members.map((b) => b.x + b.w)) + pad
        const y1 = Math.min(...members.map((b) => b.y)) - pad - GRID.groupLabel
        const y2 = Math.max(...members.map((b) => b.y + b.h)) + pad
        grow(x2 + (g.kind === 'node' ? 12 : 0), y2)
        grow(x1, y1 - (g.kind === 'package' ? 20 : 12))
        const w = x2 - x1
        const h = y2 - y1
        const label = g.label || ''
        // A badge on the corner pushes a label that starts there past it.
        const indent = g._logo ? 8 : 0
        // A package's corner is its tab's.
        const corner = g.kind === 'package' ? y1 - 20 : y1
        if (g._logo) grow(x1 - BADGE / 2, corner - BADGE / 2)
        let frame
        if (g.kind === 'package') {
            const tw = Math.max(60, measure(label, BOLD) + 20 + indent)
            frame = `<rect x="${r1(x1)}" y="${r1(y1 - 20)}" width="${r1(tw)}" height="21" class="uml-group"/>`
                + `<rect x="${r1(x1)}" y="${r1(y1)}" width="${r1(w)}" height="${r1(h)}" class="uml-group"/>`
                + text(x1 + 10 + indent, y1 - 9.5, label, 'uml-b', 'start')
        } else if (g.kind === 'node') {
            frame = `<path d="M${r1(x1)} ${r1(y1)}L${r1(x1 + 12)} ${r1(y1 - 12)}H${r1(x2 + 12)}V${r1(y2 - 12)}L${r1(x2)} ${r1(y2)}" class="uml-group"/>`
                + `<rect x="${r1(x1)}" y="${r1(y1)}" width="${r1(w)}" height="${r1(h)}" class="uml-group"/>`
                + line(x2, y1, x2 + 12, y1 - 12, 'uml-frame')
                + text(x1 + 10 + indent, y1 + 13, label, 'uml-b', 'start')
        } else if (g.kind === 'frame') {
            const tag = frameTag(x1, y1, label || 'frame', measure, indent)
            frame = `<rect x="${r1(x1)}" y="${r1(y1)}" width="${r1(w)}" height="${r1(h)}" class="uml-group"/>` + tag.svg
        } else {
            frame = `<rect x="${r1(x1)}" y="${r1(y1)}" width="${r1(w)}" height="${r1(h)}" rx="4" class="uml-group"/>`
                + text(x1 + w / 2, y1 + 13, label, 'uml-b')
        }
        svg.push(cue(0, frame + badge(g._logo, x1, corner)))
    })

    // Relations: straight, clipped at each outline; parallels fan out.
    const pairs = new Map()
    const edges = (d.edges || []).filter((e) => boxes.has(e.from) && boxes.has(e.to))
    edges.forEach((e) => {
        const key = [e.from, e.to].sort().join('|')
        pairs.set(key, (pairs.get(key) || 0) + 1)
    })
    const seen = new Map()
    const labels = []
    const crossings = []
    // Everything a label must not land on: the boxes, then each label placed.
    const taken = [...boxes.values()].map((b) => ({x: b.x - 3, y: b.y - 3, w: b.w + 6, h: b.h + 6}))
    boxes.forEach((b) => b.node.kind === 'decision' && b.size.above.length && taken.push(aboveRect(b)))
    boxes.forEach((b) => b.node._logo && taken.push({x: b.x - BADGE / 2, y: b.y - BADGE / 2, w: BADGE, h: BADGE}))
    const free = (r) => !taken.some((t) => r.x < t.x + t.w && t.x < r.x + r.w && r.y < t.y + t.h && t.y < r.y + r.h)
    const place = (r) => { taken.push(r); grow(r.x, r.y); grow(r.x + r.w, r.y + r.h) }
    edges.forEach((e) => {
        const style = EDGE_STYLE[e.kind] || EDGE_STYLE.association
        const a = boxes.get(e.from)
        const b = boxes.get(e.to)
        const dash = style.dash ? ' uml-dash' : ''
        const edgeBeat = Math.max(beatOf.get(e.from), beatOf.get(e.to)) + 1

        if (a === b) {
            // A self association: a loop off the top-right corner.
            const x = a.x + a.w
            const y = a.y
            svg.push(cue(edgeBeat, `<path d="M${r1(x - 24)} ${r1(y)}V${r1(y - 26)}H${r1(x + 26)}V${r1(y + 24)}H${r1(x)}" class="uml-line${dash}"/>`
                + arrowEnd(style.to, x, y + 24, -1, 0)))
            if (e.label) labels.push(cue(edgeBeat, text(x + 30, y - 30, e.label, 'uml-t uml-halo', 'start')))
            if (e.from_label) labels.push(cue(edgeBeat, text(x + 32, y + 14, e.from_label, 'uml-s uml-halo', 'start')))
            if (e.to_label) labels.push(cue(edgeBeat, text(x - 30, y - 10, e.to_label, 'uml-s uml-halo', 'end')))
            grow(x + 32 + measure(e.label || '', FONT), y - 40)
            if (e.label) taken.push({x: x + 30, y: y - 38, w: measure(e.label, FONT), h: 16})

            return
        }

        const key = [e.from, e.to].sort().join('|')
        const total = pairs.get(key)
        const k = seen.get(key) || 0
        seen.set(key, k + 1)
        const ac = centre(a)
        const bc = centre(b)
        const len = Math.hypot(bc[0] - ac[0], bc[1] - ac[1]) || 1
        const ux = (bc[0] - ac[0]) / len
        const uy = (bc[1] - ac[1]) / len
        // The normal below flips with the edge's direction, so the offset
        // flips with it: a→b and b→a would otherwise land on one line.
        const offset = (k - (total - 1) / 2) * 14 * (key.startsWith(`${e.from}|`) ? 1 : -1)
        const ox = -uy * offset
        const oy = ux * offset
        const [x0, y0] = clip(a, bc[0] + ox, bc[1] + oy).map((v, i) => v + (i ? oy : ox) * 0.999)
        const [x1, y1] = clip(b, ac[0] + ox, ac[1] + oy).map((v, i) => v + (i ? oy : ox) * 0.999)
        const lux = (x1 - x0) / (Math.hypot(x1 - x0, y1 - y0) || 1)
        const luy = (y1 - y0) / (Math.hypot(x1 - x0, y1 - y0) || 1)

        // A line through another box is hidden behind it and seems to start
        // there. The server refuses only the obvious cases (it cannot measure);
        // here every box has its real size, so the preview can say it exactly.
        boxes.forEach((other) => {
            if (other !== a && other !== b && segmentHitsRect(x0, y0, x1, y1, other)) {
                crossings.push(`A relação "${e.from}" → "${e.to}" passa por cima de "${other.node.id}".`)
            }
        })

        svg.push(cue(edgeBeat, line(x0, y0, x1, y1, `uml-line${dash}`)
            + arrowEnd(style.to, x1, y1, lux, luy)
            + (style.from ? arrowEnd(style.from, x0, y0, -lux, -luy) : '')))

        // End labels first — multiplicity and role belong at their end and
        // have nowhere else to go — then the name, which may slide.
        // Multiplicity on one side of the line, role on the other — the
        // reference's "1 above, manager below".
        const endLabel = (value, role, ex, ey, dx, dy) => {
            const px = -dy
            const py = dx
            const flip = Math.abs(dy) > 0.9 ? 1 : (py > 0 ? -1 : 1)
            ;[[value, flip], [role, -flip]].forEach(([words, side]) => {
                if (!words) return
                const lx = ex + dx * 20 + px * 11 * side
                const ly = ey + dy * 20 + py * 11 * side
                const w = measure(words, SMALL)
                labels.push(cue(edgeBeat, text(lx, ly, words, 'uml-s uml-halo')))
                place({x: lx - w / 2, y: ly - 8, w, h: 16})
            })
        }
        endLabel(e.from_label, e.from_role, x0, y0, lux, luy)
        endLabel(e.to_label, e.to_role, x1, y1, -lux, -luy)

        // The name sits beside the line, off it on the side the normal points
        // up (or right, for a vertical line), anchored on its near end so a
        // diagonal never runs through the words. It starts at the middle and
        // slides along the line until it lands on neither a box nor another
        // label; with no free spot it keeps the middle.
        const words = [style.stereo ? `«${style.stereo}»` : '', e.label || ''].filter(Boolean).join(' ')
        if (words) {
            let nx = -luy
            let ny = lux
            if (ny > 0 || (Math.abs(ny) < 0.01 && nx < 0)) { nx = -nx; ny = -ny }
            const anchor = Math.abs(nx) < 0.3 ? 'middle' : nx > 0 ? 'start' : 'end'
            const tw = measure(words, FONT)
            const at = (t) => {
                const mx = x0 + (x1 - x0) * t + nx * 10
                const my = y0 + (y1 - y0) * t + ny * 10
                const left = anchor === 'start' ? mx : anchor === 'end' ? mx - tw : mx - tw / 2

                return {mx, my, rect: {x: left - 2, y: my - 9, w: tw + 4, h: 18}}
            }
            const spot = [0.5, 0.38, 0.62, 0.28, 0.72, 0.2, 0.8].map(at).find((c) => free(c.rect)) || at(0.5)
            labels.push(cue(edgeBeat, text(spot.mx, spot.my, words, 'uml-t uml-halo', anchor)))
            place(spot.rect)
        }
    })

    boxes.forEach((box) => svg.push(cue(beatOf.get(box.node.id), drawNode(box.node, box, measure))))
    svg.push(...labels)

    const m = GRID.margin
    const dx = m - minX
    const dy = m - minY

    return {
        beats: 2 * boxes.size,
        width: Math.ceil(maxX - minX + 2 * m),
        height: Math.ceil(maxY - minY + 2 * m),
        warnings: crossings,
        body: `<g transform="translate(${r1(dx)} ${r1(dy)})">${svg.join('')}</g>`,
    }
}

/* ------------------------------------------------------------- public -- */

/**
 * The AUTHOR's shape (what a page holds and the editor previews) into the
 * shape the layouts read. UmlDiagram::parse() emits the second one for the
 * reader; the editor's preview hands over the raw JSON, so the defaults and the
 * fragment operands have to be filled in here too, or a fragment the author
 * just typed would draw nothing.
 */
function normalizeItems(items, ids) {
    const known = (id) => id === undefined || id === null || ids.has(id)

    return (Array.isArray(items) ? items : []).filter((item) => item && typeof item === 'object').map((item) => {
        if (item.fragment) {
            const operands = Array.isArray(item.operands)
                ? item.operands
                : [{label: item.label, messages: item.messages}, ...(Array.isArray(item.else) ? item.else : [])]

            return {fragment: item.fragment, operands: operands.map((o) => ({label: o?.label || '', messages: normalizeItems(o?.messages, ids)}))}
        }
        if (item.divider !== undefined) return item
        if (item.ref !== undefined || item.note !== undefined || item.state !== undefined) {
            // Over nothing it is drawn: a note or a ref nobody placed yet.
            const over = [].concat(item.over ?? []).filter((id) => typeof id === 'string' && ids.has(id))

            return over.length ? {...item, over} : null
        }
        // A message to a participant that does not exist (yet) is skipped.
        if (!known(item.from) || !known(item.to) || (!item.from && !item.to)) return null

        return {...item, label: item.label || '', kind: item.kind || 'sync'}
    }).filter(Boolean)
}

function normalize(d) {
    // `_logo`: the badge an element bound to a solution wears, when that
    // solution has a logo. The map comes from the page, never from the author.
    const logos = d.logos && typeof d.logos === 'object' ? d.logos : {}
    const logoOf = (item) => (typeof item.solution === 'string' && typeof logos[item.solution] === 'string' ? logos[item.solution] : null)

    if (d.type === 'sequence') {
        const participants = (Array.isArray(d.participants) ? d.participants : []).filter((p) => p && p.id)
            .map((p) => ({kind: 'object', label: p.id, ...p, _logo: logoOf(p)}))

        return {...d, participants, messages: normalizeItems(d.messages, new Set(participants.map((p) => p.id)))}
    }

    return {
        ...d,
        nodes: (Array.isArray(d.nodes) ? d.nodes : []).filter((n) => n && n.id).map((n) => ({kind: 'class', ...n, _logo: logoOf(n)})),
        edges: (Array.isArray(d.edges) ? d.edges : []).filter((e) => e && e.from && e.to).map((e) => ({kind: 'association', ...e})),
        groups: (Array.isArray(d.groups) ? d.groups : []).filter((g) => g && Array.isArray(g.nodes)).map((g) => ({...g, _logo: logoOf(g)})),
    }
}

/**
 * The diagram as SVG markup at its natural size — or an Error when there is
 * nothing that can be drawn. The reader never gets there (UmlDiagram refuses
 * such a diagram on the server); the editor's preview does while somebody
 * types, and a thrown error is what makes its block SAY so instead of showing
 * an empty box.
 */
export function renderUml(diagram, measure) {
    diagram = normalize(diagram)
    if (diagram.type === 'sequence' ? !diagram.participants.length : !diagram.nodes.length) {
        throw new Error(diagram.type === 'sequence' ? 'Nenhum participante para desenhar.' : 'Nenhum elemento para desenhar.')
    }
    const drawn = diagram.type === 'sequence' ? renderSequence(diagram, measure) : renderGrid(diagram, measure)
    if (!Number.isFinite(drawn.width) || !Number.isFinite(drawn.height) || drawn.body.includes('NaN')) {
        throw new Error('O diagrama não pôde ser desenhado.')
    }
    const label = diagram.title || diagram.type
    const uid = `ak-uml-${++figures}`
    const beats = drawn.beats || 0

    return {
        width: drawn.width,
        height: drawn.height,
        warnings: drawn.warnings || [],
        // How long one play lasts, in seconds (the last beat's delay + its rise).
        duration: beats * motionStep(beats) + MOTION.rise,
        svg: `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${drawn.width} ${drawn.height}" width="${drawn.width}" height="${drawn.height}"`
            + ` id="${uid}" role="img" aria-label="${esc(label)}" aria-hidden="true" class="ak-uml__svg">${figureStyle(uid)}${motionStyle(uid, beats, drawn.grows)}${drawn.body}</svg>`,
    }
}

const EXPAND_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3.75v4.5m0-4.5h4.5m-4.5 0L9 9M3.75 20.25v-4.5m0 4.5h4.5m-4.5 0L9 15M20.25 3.75h-4.5m4.5 0v4.5m0-4.5L15 9m5.25 11.25h-4.5m4.5 0v-4.5m0 4.5L15 15"/></svg>'
const COLLAPSE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 9V4.5M9 9H4.5M9 9 3.75 3.75M9 15v4.5M9 15H4.5M9 15l-5.25 5.25M15 9h4.5M15 9V4.5M15 9l5.25-5.25M15 15h4.5M15 15v4.5m0-4.5 5.25 5.25"/></svg>'
const ACTUAL_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607ZM10.5 7.5v6m3-3h-6"/></svg>'

const CODE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17.25 6.75 22.5 12l-5.25 5.25m-10.5 0L1.5 12l5.25-5.25m7.5-3-4.5 16.5"/></svg>'
const PLAY_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z"/></svg>'

const mounted = new WeakMap()

function isExpanded(stage) {
    return document.fullscreenElement === stage || stage.classList.contains('is-expanded')
}

function syncButtons(stage, state) {
    const expanded = isExpanded(stage)
    state.expand.innerHTML = expanded ? COLLAPSE_ICON : EXPAND_ICON
    const label = expanded ? 'Sair da tela cheia' : 'Tela cheia'
    state.expand.setAttribute('aria-label', label)
    state.expand.title = label
    state.zoom.hidden = !expanded
    // The code opens in a dialog of the page, which has no place over a
    // fullscreen stage — and a full screen is for reading the picture.
    if (state.code) state.code.hidden = expanded
    stage.classList.toggle('is-actual', expanded && state.actual)
    const zoomLabel = state.actual ? 'Ajustar à tela' : 'Tamanho real'
    state.zoom.setAttribute('aria-label', zoomLabel)
    state.zoom.title = zoomLabel
    state.zoom.setAttribute('aria-pressed', state.actual ? 'true' : 'false')
}

function button(className, onClick) {
    const el = document.createElement('button')
    el.type = 'button'
    el.className = className
    el.addEventListener('click', (e) => {
        // Inside the editor this sits in a block; the click is the button's.
        e.preventDefault()
        e.stopPropagation()
        onClick()
    })

    return el
}

/**
 * Draws `diagram` into `stage` (the reader's figure or the editor's preview)
 * and gives it the fullscreen button. Native fullscreen where the browser
 * offers it on an element; a fixed overlay where it does not (iPhone Safari).
 *
 * `onCode`, passed by the editor's block on its first mount, adds the
 * "Código" button beside it: the block keeps its JSON out of sight and opens
 * it from the diagram.
 *
 * `autoplay` (the reader) plays the build-up animation (MOTION) once, the
 * first time the figure scrolls into view; until then its pieces are hidden,
 * or the reader would see the finished diagram vanish and rebuild. The
 * editor's preview does not autoplay — it repaints on every keystroke — and
 * both get "Reproduzir animação".
 */
export function mountUml(stage, diagram, {onCode = null, autoplay = false} = {}) {
    let state = mounted.get(stage)

    if (!state) {
        // motion: 'still' | 'waiting' (to be played on first view) | 'playing' (until `until`)
        state = {diagram: null, actual: false, code: null, motion: 'still', until: 0, duration: 0}
        if (onCode) {
            state.code = button('ak-uml-toggle ak-uml-toggle--code', onCode)
            state.code.innerHTML = CODE_ICON
            state.code.setAttribute('aria-label', 'Código do diagrama')
            state.code.title = 'Código do diagrama'
        }
        state.expand = button('ak-uml-toggle ak-uml-toggle--expand', () => {
            if (isExpanded(stage)) {
                if (document.fullscreenElement === stage) document.exitFullscreen?.()
                stage.classList.remove('is-expanded')
            } else if (stage.requestFullscreen && document.fullscreenEnabled) {
                stage.requestFullscreen().catch(() => stage.classList.add('is-expanded'))
            } else {
                stage.classList.add('is-expanded')
            }
            state.actual = false
            setTimeout(() => syncButtons(stage, state), 0)
        })
        state.zoom = button('ak-uml-toggle ak-uml-toggle--zoom', () => {
            state.actual = !state.actual
            syncButtons(stage, state)
        })
        state.zoom.innerHTML = ACTUAL_ICON
        state.play = button('ak-uml-toggle ak-uml-toggle--play', () => play(stage, state))
        state.play.innerHTML = PLAY_ICON
        state.play.setAttribute('aria-label', 'Reproduzir animação')
        state.play.title = 'Reproduzir animação'
        stage.addEventListener('fullscreenchange', () => {
            if (document.fullscreenElement !== stage) state.actual = false
            syncButtons(stage, state)
        })
        stage.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && stage.classList.contains('is-expanded')) {
                stage.classList.remove('is-expanded')
                state.actual = false
                syncButtons(stage, state)
            }
        })
        mounted.set(stage, state)

        // Widths are measured with the page font; once it has loaded, measure
        // again so a fallback font's widths never stay on screen.
        document.fonts?.ready?.then(() => state.diagram && paint(stage, state))

        const still = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
        if (autoplay && !still && typeof IntersectionObserver !== 'undefined') {
            state.motion = 'waiting'
            // As soon as ANY of it shows, with no margin: the pieces stay
            // hidden until this fires, so a condition the page cannot meet (a
            // margin a short page never scrolls past, a ratio a tall diagram
            // never reaches) would leave the diagram invisible for good. It
            // builds top-down, so starting as its top comes in matches the
            // scroll.
            const view = new IntersectionObserver((entries) => {
                if (!entries.some((entry) => entry.isIntersecting)) return
                view.disconnect()
                // After the font repaint above (registered first, so it
                // resolves first), which would otherwise cut the play short.
                Promise.resolve(document.fonts?.ready).then(() => play(stage, state))
            })
            view.observe(stage)
        }
    }

    state.diagram = diagram

    return paint(stage, state)
}

function play(stage, state) {
    state.motion = 'playing'
    state.until = performance.now() + state.duration * 1000
    const svg = stage.querySelector('.ak-uml__svg')
    if (!svg) return
    svg.classList.remove('is-waiting', 'is-playing')
    // A reflow between the two, or the browser would not start it over.
    void svg.getBoundingClientRect()
    svg.classList.add('is-playing')
}

/** @returns {{warnings: string[]}} what the editor's block shows under its preview */
function paint(stage, state) {
    const {svg, width, warnings, duration} = renderUml(state.diagram, measurer(getComputedStyle(stage).fontFamily))
    stage.innerHTML = svg
    state.duration = duration
    // Inline it shrinks to the column, but never below 60% of its size: past
    // that the labels stop being legible, and the stage scrolls instead.
    stage.firstElementChild.style.minWidth = `${Math.round(width * 0.6)}px`
    // A repaint mid-play (an edit in the preview) starts the play over; one
    // before the first view keeps the pieces hidden.
    if (state.motion === 'waiting') stage.firstElementChild.classList.add('is-waiting')
    else if (state.motion === 'playing' && performance.now() < state.until) play(stage, state)
    stage.append(...[state.code, state.zoom, state.play, state.expand].filter(Boolean))
    syncButtons(stage, state)

    return {warnings}
}

/** Reader side: every figure GitbookRenderer emitted with its data. */
export function init() {
    document.querySelectorAll('figure[data-ak-uml]:not([data-ak-uml-ready])').forEach((figure) => {
        let diagram
        let logos
        try {
            diagram = JSON.parse(figure.dataset.akUml || 'null')
            logos = JSON.parse(figure.dataset.akUmlLogos || '{}')
        } catch {
            return
        }
        if (diagram && logos) diagram.logos = logos

        const stage = figure.querySelector('[data-ak-uml-stage]')
        if (!diagram || !stage) return

        figure.dataset.akUmlReady = '1'
        try {
            mountUml(stage, diagram, {autoplay: true})
            figure.classList.add('is-drawn')
        } catch {
            // The text stays: it is the documentation, the picture is a view of it.
            delete figure.dataset.akUmlReady
        }
    })
}
