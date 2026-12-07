{{-- App\View\Components\Watch\Notebooks. --}}
<div id="{{ $domId }}" class="overflow-hidden rounded-card border border-line bg-surface shadow-card">
    <ul class="divide-y divide-line">
        @foreach ($rows as $row)
            @php($notebook = $row['notebook'])
            <li class="flex items-center gap-4 px-5 py-3">
                <form id="watch-notebook-{{ $notebook->id }}" class="hidden">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="enabled" value="{{ $notebook->watch_enabled ? '0' : '1' }}">
                </form>
                <x-forms.button type="button" variant="ghost" data-ak-ajax="watch-notebook-{{ $notebook->id }}"
                    data-ak-action="{{ route('watch.notebooks.update', $notebook) }}"
                    aria-pressed="{{ $notebook->watch_enabled ? 'true' : 'false' }}" aria-label="Acompanhar {{ $notebook->name }}"
                    class="shrink-0 !h-6 !w-11 !rounded-full !p-0 {{ $notebook->watch_enabled ? '!bg-accent' : '!bg-line-2' }}">
                    <span @class(['block size-5 rounded-full bg-white shadow transition-transform', 'translate-x-[10px]' => $notebook->watch_enabled, '-translate-x-[10px]' => ! $notebook->watch_enabled])></span>
                </x-forms.button>

                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-ink">{{ $notebook->name }}</p>
                    <p class="mt-0.5 text-xs text-muted">
                        {{ $notebook->pages_count }} {{ $notebook->pages_count === 1 ? 'página' : 'páginas' }}{{ $notebook->published_at ? '' : ' · não publicado' }}{{ $row['read'] ? ' · lido ' . \Illuminate\Support\Carbon::parse($row['read'])->diffForHumans() : ' · ainda não lido' }}
                    </p>
                </div>

                @if ($row['failed'] > 0)
                    <span class="rounded-full bg-hot-soft px-2 py-0.5 text-[11px] font-medium text-hot" title="Serão lidas de novo na próxima leitura">
                        {{ $row['failed'] }} {{ $row['failed'] === 1 ? 'página não lida' : 'páginas não lidas' }}
                    </span>
                @endif
                <span class="w-24 shrink-0 text-right text-xs tabular-nums text-muted">{{ $row['open'] }} em aberto</span>
            </li>
        @endforeach
    </ul>
</div>
