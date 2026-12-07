<x-ui.panel-header :title="$item->kind->label()" />
<div class="flex-1 overflow-y-auto">
    <x-watch.item-panel :item="$item" :filters="$filters" />
</div>
