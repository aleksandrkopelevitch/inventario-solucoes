@props(['item'])

<div class="border-b border-line px-5 py-3">
    <h3 class="text-sm font-semibold text-ink"><a href="{{ $item->sourceUrl() }}" target="_blank" rel="noopener" class="hover:underline">{{ $item->page->title }}</a></h3>
    <p class="mt-0.5 text-xs text-muted">{{ $item->page->notebook->name }}</p>
</div>
