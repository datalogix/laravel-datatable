@php

$searchModel = $builder->name ? "dataTableStates.{$builder->name}.search" : 'dataTableStates.search';
$perPageModel = $builder->name ? "dataTableStates.{$builder->name}.perPage" : 'dataTableStates.perPage';
$actionsSlot = $actionsSlot ?? (isset($actions) ? $actions : null);
$hasSearch = $builder->hasSearch();
$hasFilters = $builder->hasFilters();
$hasActionsSlot = $actionsSlot && $actionsSlot->isNotEmpty();
$hasPerPageOptions = $builder->hasPerPageOptions();
$hasSettings = $builder->hasColumnToggle()
    || $builder->hasColumnDraggable()
    || $builder->hasColumnResizable()
    || $builder->hasColumnPinnable()
    || $builder->isImportable()
    || $builder->isExportable();
$hasNonDefaultState = $builder->hasNonDefaultState($state);

@endphp
@if ($hasSearch || $hasFilters || $hasActionsSlot || $hasPerPageOptions || $hasSettings || $hasNonDefaultState)
    <div class="flex items-end gap-4 w-full">
        @if ($hasSearch || $hasFilters)
            <div class="flex-1 flex **:data-tallkit-field:flex-1 flex-wrap gap-4">
                @if ($hasSearch)
                    @include('datatable::filters.input', [
                        'model' => $searchModel,
                        'attributes' => TALLKit::attributes(['name' => 'search', 'type' => 'search', 'aria-label' => __('Search')]),
                        'label' => null,
                        'value' => null,
                        'placeholder' => 'Search...'
                    ])
                @endif

                @if ($hasFilters)
                    @foreach ($builder->filters() as $filter)
                        {!! $filter->render($state, $builder->name) !!}
                    @endforeach
                @endif
            </div>
        @endif

        @if ($hasActionsSlot || $hasPerPageOptions || $hasSettings || $hasNonDefaultState)
            <div class="ml-auto flex items-end gap-2">
                @if ($hasActionsSlot)
                    <div {{ $actionsSlot->attributes }}>
                        {{ $actionsSlot }}
                    </div>
                @endif

                @if ($hasPerPageOptions)
                    @include('datatable::filters.select', [
                        'model' => $perPageModel,
                        'attributes' => TALLKit::attributes(['class' => 'w-20', 'name' => 'perPage', 'aria-label' => __('Items per page')]),
                        'label' => null,
                        'value' => null,
                        'placeholder' => false,
                        'loading' => false,
                        'options' => $builder->availablePerPageOptions(),
                    ])
                @endif

                @if ($hasNonDefaultState)
                    @include('datatable::clear-filters', ['builder' => $builder])
                @endif

                @if ($hasSettings)
                    @include('datatable::settings', ['builder' => $builder])
                @endif
            </div>
        @endif
    </div>
@endif
