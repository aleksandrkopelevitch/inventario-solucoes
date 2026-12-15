---
description: "Blade views: the x-forms components, never a raw button/input/select/textarea/label, and the standing exceptions"
paths:
  - "resources/views/**/*.blade.php"
---

# Blade components

Use custom form components instead of raw HTML — **never write a raw `<button>`, `<input>`, `<select>`, `<textarea>`, or `<label>`**. The rule is about the app's CONTROLS, not about the elements: what it forbids is hand-rolling a second `<x-forms.button>` (relief, spinner/label spans, padding, focus ring) next to the real one. Two places legitimately emit the raw element:

- **The form components themselves** (`components/forms/*.blade.php`) — they are the primitives the rule points at; `chips` and `image-upload` build their own controls for the same reason.
- **A control that is accessibly a button but is not one of the app's buttons**: a link-styled action (`text-accent hover:underline`, driven by `data-ak-ajax` over a hidden bodyless form), a disclosure or dropdown trigger, a sortable `<th>`, a row that jumps to a section, the fake search field that opens the palette, a `data-close` ×. Giving one of those `<x-forms.button>` chrome would be the mistake, not the fix.

The line is whether the thing READS as a button — and when it does, use the component even for an icon: `components/notebooks/index.blade.php` uses `<x-forms.button variant="ghost">` for the pencil precisely so the trash beside it would not become a second exception. Standing exceptions, all of the second kind — under `resources/views/components/`: `docs/notebook-switcher`, `documentation/pages-nav`, `documentation/search-panel`, `layouts/public-docs`, `notebooks/share-panel`, `people/access`, `people/accounts`, `solutions/notebooks`, `ui/public-link`, `ui/sortable-th`, `watch/item-panel`; plus `resources/views/profile/edit.blade.php`.

The components:
`<x-forms.input>`, `<x-forms.select>`, `<x-forms.textarea>`, `<x-forms.button>`, `<x-forms.label>`, `<x-forms.file>`, `<x-forms.checkbox>`, `<x-forms.radio-group>`, `<x-forms.radio>`, `<x-forms.field>` (label+hint+error wrapper), `<x-forms.toggle>` (boolean switch), `<x-forms.image-upload>`, `<x-forms.chips>` (multi-select with role)

The `<x-forms.button>` component emits the `data-spinner` / `data-label` spans
itself — never write them at a call site — and accepts an optional `type`
attribute (default: `submit`):

```html
<x-forms.button>Salvar</x-forms.button>
<x-forms.button type="button">Cancelar</x-forms.button>
```

Never pass `type="button"` on a button that also carries `data-ak-ajax` — Enter
stops working, silently (see `ppr/rules/js-modules-and-ajax.md`).

Icons: `<x-heroicon-o-home class="w-5 h-5" />` (outline) or `<x-heroicon-s-home />` (solid).
