@php
    $loading = $builder->getLoadingIndicator();
@endphp
@if ($loading)
    <div
        wire:loading.flex
        wire:target="{{ $builder->name ? "dataTableStates.{$builder->name}" : 'dataTableStates' }},sortNamedDataTableBy,pageNamedDataTableBy,runAction,runBulkAction"
        class="absolute inset-0 w-full h-full bg-white/70 dark:bg-zinc-900/70 z-1000 hidden items-center justify-center rounded"
    >
        <tk:loading :variant="$loading" />
    </div>
@endif
