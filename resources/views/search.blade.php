@php
    $searchModel = $builder->name ? "dataTableStates.{$builder->name}.search" : 'dataTableStates.search';
    $perPageModel = $builder->name ? "dataTableStates.{$builder->name}.perPage" : 'dataTableStates.perPage';
    $actionsSlot = $actionsSlot ?? (isset($actions) ? $actions : null);
    $hasSearch = $builder->hasSearch();
    $hasFilters = $builder->hasFilters();
    $hasActionsSlot = $actionsSlot && $actionsSlot->isNotEmpty();
    $hasPerPageOptions = $builder->hasPerPageOptions();
@endphp
@if ($hasSearch || $hasFilters || $hasActionsSlot || $hasPerPageOptions)
    <div class="flex gap-4 w-full">
        @if ($hasSearch || $hasFilters)
            <div class="flex-1 flex **:data-tallkit-field:flex-1 flex-wrap gap-4">
                @if ($hasSearch)
                    @include('datatable::filters.input', [
                        'model' => $searchModel,
                        'attributes' => new \Illuminate\View\ComponentAttributeBag(['name' => 'search', 'type' => 'search', 'aria-label' => __('Search')]),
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

        @if ($hasActionsSlot || $hasPerPageOptions)
            <div class="ml-auto space-y-4">
                @if ($hasActionsSlot)
                    <div {{ $actionsSlot->attributes }}>
                        {{ $actionsSlot }}
                    </div>
                @endif

                @if ($hasPerPageOptions)
                    @include('datatable::filters.select', [
                        'model' => $perPageModel,
                        'attributes' => new \Illuminate\View\ComponentAttributeBag(['class' => 'w-20', 'name' => 'perPage', 'aria-label' => __('Items per page')]),
                        'label' => null,
                        'value' => null,
                        'placeholder' => false,
                        'options' => $builder->availablePerPageOptions(),
                    ])
                @endif
            </div>
        @endif
    </div>
@endif
