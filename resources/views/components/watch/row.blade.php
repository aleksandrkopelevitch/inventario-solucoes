@props(['item', 'filters' => [], 'draggable' => false])

{{-- One item: a row of the list, a card of the Kanban. All of it opens the panel, where
     "Mover para" does what dragging does. --}}
@php
    $icon = match ($item->kind) {
        \App\Enums\WatchKind::Task               => 'clipboard-document-check',
        \App\Enums\WatchKind::Expiration         => 'clock',
        \App\Enums\WatchKind::Recurring          => 'arrow-path',
        \App\Enums\WatchKind::OwnerlessSolutions => 'user-minus',
        \App\Enums\WatchKind::ExposedCredential  => 'key',
    };
    $flag = $item->page_state->flag();
@endphp

<a href="#" data-ak-panel-open data-ak-panel-size="medium"
    data-ak-panel-url="{{ route('watch.show', ['item' => $item, 'filter' => $filters]) }}"
    @if ($draggable) draggable="true" data-ak-watch-move="{{ route('watch.move', ['item' => $item, 'filter' => $filters]) }}" data-ak-watch-id="{{ $item->id }}" @else draggable="false" @endif
    class="flex items-start gap-3 px-5 py-3 no-underline hover:bg-raised/40 kanban:flex-wrap kanban:gap-x-2 kanban:gap-y-1.5 kanban:rounded-field kanban:border kanban:border-line kanban:bg-surface kanban:px-3 kanban:py-2.5 kanban:shadow-sm data-dragging:opacity-40 data-drop:!shadow-[0_-3px_0_var(--color-accent)]">
    <x-dynamic-component :component="'heroicon-o-' . $icon" class="mt-0.5 size-4 shrink-0 text-faint" title="{{ $item->kind->label() }}" />

    <span class="min-w-0 flex-1">
        <span class="block text-sm font-medium text-ink">{{ $item->title }}</span>
        <span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
            @if ($item->page)
                <span class="max-w-full truncate">{{ $item->page->notebook->name }} · {{ $item->page->title }}</span>
            @endif
            @if ($item->joined->isNotEmpty())
                <span>+ {{ $item->joined->count() }} {{ $item->joined->count() === 1 ? 'página' : 'páginas' }}</span>
            @endif
            @foreach ($item->labels as $label)
                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $label->chipClass() }}">{{ $label->name }}</span>
            @endforeach
            @if ($flag)
                <span class="rounded-full bg-hot-soft px-2 py-0.5 text-[11px] font-medium text-hot">{{ $flag }}</span>
            @endif
            @if ($item->dismissed_reason)
                <span class="rounded-full bg-raised px-2 py-0.5 text-[11px] font-medium text-muted">{{ $item->dismissed_reason->label() }}</span>
            @endif
        </span>
    </span>

    <span class="flex w-40 shrink-0 flex-col items-end gap-0.5 text-right text-xs max-sm:w-28 kanban:w-full kanban:flex-row kanban:flex-wrap kanban:gap-x-2 kanban:pl-6 kanban:text-left">
        @if ($item->due_at)
            <span @class(['font-semibold tabular-nums', 'text-crit' => $item->isOverdue(), 'text-ink' => ! $item->isOverdue()])>{{ $item->dueLabel() }}</span>
            @if ($item->dueDistance())
                <span @class(['text-crit' => $item->isOverdue(), 'text-muted' => ! $item->isOverdue()])>{{ $item->dueDistance() }}</span>
            @endif
        @endif
        @if ($item->owners->isNotEmpty())
            <span class="max-w-full truncate text-body">{{ $item->owners->pluck('name')->join(', ') }}</span>
        @elseif ($item->missing() !== [])
            <span class="text-hot">{{ $item->missing()[0] }}</span>
        @endif
    </span>
</a>
