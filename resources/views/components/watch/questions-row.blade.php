@props(['questions', 'column', 'filters' => [], 'draggable' => false])

{{-- The open questions of one page, as one row. Dragged, they all go; the ones already
     answered are brought back one by one, from the checklist. --}}
@php
    $page = $questions->first()->page;
    $draggable = $draggable && $column !== \App\Enums\WatchColumn::Done;
@endphp

<a href="#" data-ak-panel-open data-ak-panel-size="medium"
    data-ak-panel-url="{{ route('watch.checklist', ['page' => $page, 'column' => $column, 'filter' => $filters]) }}"
    @if ($draggable) draggable="true" data-ak-watch-move="{{ route('watch.move-selection', ['filter' => $filters]) }}" data-ak-watch-items="{{ $questions->modelKeys() ? implode(',', $questions->modelKeys()) : '' }}" @else draggable="false" @endif
    class="flex items-start gap-3 px-5 py-3 no-underline hover:bg-raised/40 kanban:rounded-field kanban:border kanban:border-line kanban:bg-surface kanban:px-3 kanban:py-2.5 kanban:shadow-sm data-dragging:opacity-40 data-drop:!shadow-[0_-3px_0_var(--color-accent)]">
    <x-heroicon-o-list-bullet class="mt-0.5 size-4 shrink-0 text-faint" />
    <span class="min-w-0 flex-1">
        <span class="block text-sm font-medium text-ink">{{ $questions->count() }} perguntas em aberto</span>
        <span class="mt-0.5 block truncate text-xs text-muted">{{ $page->notebook->name }} · {{ $page->title }}</span>
    </span>
</a>
