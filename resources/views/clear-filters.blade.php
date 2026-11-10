@php
    $hasNonDefaultState = $builder->hasNonDefaultState($state);
@endphp
@if ($hasNonDefaultState)
    <tk:button
        icon="filter-off-outline"
        tooltip="Clear filters"
        wire:click="resetNamedDataTableFilters({{ Js::from($builder->key) }})"
    />
@endif
