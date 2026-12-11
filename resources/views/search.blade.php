@php
    $searchModel = $builder->name ? "dataTableStates.{$builder->name}.search" : 'dataTableStates.search';
    $actionsSlot = $actions ?? null;
    $hasSearch = $builder->hasSearch();
    $hasFilters = $builder->hasFilters();
    $hasActionsSlot = $actionsSlot && $actionsSlot->isNotEmpty();
    $hasSettings = $builder->hasToggleableColumns()
        || $builder->hasDraggableColumns()
        || $builder->hasResizableColumns()
        || $builder->hasPinnableColumns()
        || $builder->canImport()
        || $builder->canExport();
    $hasNonDefaultState = $builder->hasNonDefaultState($state);
@endphp
@if ($hasSearch || $hasFilters || $hasActionsSlot || $hasSettings || $hasNonDefaultState)
    <div class="flex w-full items-end gap-4">
        @if ($hasSearch || $hasFilters)
            <div class="flex flex-1 flex-wrap gap-4 **:data-tallkit-field:flex-1">
                @if ($hasSearch)
                    @include('datatable::filters.input', [
                        'model' => $searchModel,
                        'attributes' => TALLKit::attributesMerge([
                            'name' => 'search',
                            'type' => 'search',
                            'aria-label' => __('Search'),
                            // What the search keeps of it: typed past this, the rest would be dropped without a word.
                            'maxlength' => config('datatable.max_search_length'),
                        ]),
                        'label' => null,
                        'value' => null,
                        'placeholder' => 'Search...',
                    ])
                @endif

                @if ($hasFilters)
                    @foreach ($builder->getFilters() as $filter)
                        {!! $filter->render($state, $builder->name) !!}
                    @endforeach
                @endif
            </div>
        @endif

        @if ($hasActionsSlot || $hasSettings || $hasNonDefaultState)
            <div class="ml-auto flex items-end gap-2">
                @if ($hasActionsSlot)
                    <div {{ $actionsSlot->attributes }}>{{ $actionsSlot }}</div>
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
