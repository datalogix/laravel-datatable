@php

$loading = $builder->getLoadingIndicator();
$booting = $loading && ($builder->hasColumnToggle() || $builder->hasColumnDraggable() || $builder->hasColumnResizable() || $builder->hasColumnPinnable());
$stateModel = $builder->name ? "dataTableStates.{$builder->name}" : 'dataTableStates';

$targets = [
    "{$stateModel}.page",
    "{$stateModel}.perPage",
    'sortNamedDataTableBy',
    'pageNamedDataTableBy',
    'resetNamedDataTableFilters',
    'runAction',
    'runBulkAction',
];

@endphp
@if ($loading)
    <div
        wire:loading.flex.delay.short
        wire:target="{{ implode(',', $targets) }}"
        class="absolute inset-0 w-full h-full bg-white/70 dark:bg-zinc-900/70 z-1000 hidden items-center justify-center rounded"
    >
        <tk:loading :variant="$loading" />
    </div>
@endif
@if ($booting)
    {{-- Covers the table until the table has applied the stored column visibility, order and widths (it says so with table-ready). wire:ignore keeps morphs from bringing it back. --}}
    <div
        wire:ignore
        x-show="! ready"
        class="absolute inset-0 w-full h-full bg-white dark:bg-zinc-900 z-1000 flex items-start justify-center pt-32 rounded"
    >
        <tk:loading :variant="$loading" />
    </div>
@endif
