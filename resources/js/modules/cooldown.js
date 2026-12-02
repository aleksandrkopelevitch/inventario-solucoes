/**
 * A button that may not be pressed again before a moment the SERVER chose —
 * the Split Fiscal dashboard's "Atualizar agora", whose ten-second cooldown is
 * global (every person and the magic link share it).
 *
 *   <x-forms.button data-ak-cooldown-until="{{ epoch ms or '' }}"
 *                   data-ak-cooldown-text="Aguarde {s}s">
 *       <span data-ak-cooldown-label>Atualizar agora</span>
 *   </x-forms.button>
 *
 * The server is what enforces it; this only keeps the screen honest. The
 * response to a press swaps in a fresh copy of the button carrying the new
 * instant (and so does a page load inside someone else's cooldown), and
 * `init()` — re-run after every swap — disables it, counts down in the label,
 * then gives the label back.
 */

const ticking = new WeakSet()

function start(button) {
    const until = Number(button.dataset.akCooldownUntil)
    if (!until || until <= Date.now() || ticking.has(button)) return

    const label = button.querySelector('[data-ak-cooldown-label]')
    const original = label?.textContent ?? ''
    const template = button.dataset.akCooldownText || 'Aguarde {s}s'

    ticking.add(button)
    button.setAttribute('disabled', 'disabled')
    button.setAttribute('aria-disabled', 'true')

    const paint = () => {
        const left = Math.ceil((until - Date.now()) / 1000)

        if (left <= 0 || !button.isConnected) {
            clearInterval(timer)
            ticking.delete(button)
            button.removeAttribute('disabled')
            button.removeAttribute('aria-disabled')
            if (label) label.textContent = original
            return
        }

        if (label) label.textContent = template.replace('{s}', String(left))
    }

    const timer = setInterval(paint, 250)
    paint()
}

export function init() {
    document.querySelectorAll('[data-ak-cooldown-until]').forEach(start)
}
