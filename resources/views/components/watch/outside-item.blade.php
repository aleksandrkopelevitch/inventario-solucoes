@props(['item'])

<a href="#" data-ak-panel-open data-ak-panel-size="medium" data-ak-panel-url="{{ route('watch.show', $item) }}" class="min-w-0 flex-1 no-underline">
    <span class="block break-words text-sm text-ink hover:underline">{{ $item->title }}</span>
    <span class="block text-xs text-muted">{{ collect([$item->risk?->label(), $item->dueLabel()])->filter()->join(' · ') }}</span>
</a>
