@if ($builder->hasColumns())
    {{-- The Alpine component on the div below (resources/js/datatable.js), once per page, before the first table. --}}
    @assets
        {{ \Datalogix\DataTable\Support\DataTableScript::tag() }}
    @endassets

    <div
        {{-- An x-data of the tag's own would come first and win over this one, which the whole table needs. --}}
        {{ $attributes->except('x-data')->class('relative space-y-4') }}
        x-data="datalogixDataTable({{
            Js::from([
                'key' => $builder->key,
                'modals' => array_filter([
                    'export' => $builder->canExport() ? $livewire->dataTableModalName('export', $builder) : null,
                    'import' => $builder->canImport() ? $livewire->dataTableModalName('import', $builder) : null,
                ]),
                'columnFilterModels' => (object) $builder->columnFilterModels(),
            ])
        }})"
        {{-- .stop: a data table nested in an expanded row announces its own table to itself only. --}}
        x-on:table-ready.stop="ready = true"
        x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"
        x-on:datatable-cell-refused.window="cellRefused($event.detail.cell)"
    >
        @include('datatable::loading', ['builder' => $builder])
        @include('datatable::header', ['builder' => $builder])
        @include('datatable::search', ['builder' => $builder])

        {{-- The table announces ready and column-toggled on the <table> itself, without bubbling: passed on to this component as table-*. --}}
        <tk:table
            :attributes="TALLKit::attributesMerge([
                'container:x-init' => $builder->hasBulkActions()
                    ? '$watch(() => $wire.dataTableStates' . ($builder->name ? '[' . Js::from($builder->name) . ']' : '') . ', () => resetSelection())'
                    : null,
                'x-on:ready' => '$dispatch(\'table-ready\')',
                'x-on:column-toggled' => '$dispatch(\'table-column-visibility\', $event.detail)',
            ], $builder->getAttributesBag())"
            :row-selection="$builder->hasBulkActions()"
            :draggable="$builder->hasDraggableColumns()"
            :resizable="$builder->hasResizableColumns()"
            :toggleable="$builder->hasToggleableColumns()"
            :pinnable="$builder->hasPinnableColumns()"
            :persist="$livewire->dataTableStorageKey($builder)"
            :column-max-min-width="$builder->getColumnMinWidthCap() ?? 0"
        >
            @include('datatable::colgroup', ['builder' => $builder])
            <tk:table.columns>
                @include('datatable::bulk-actions', ['builder' => $builder])
                @include('datatable::filterables', ['builder' => $builder])
                @include('datatable::columns', ['builder' => $builder])
            </tk:table.columns>
            @include('datatable::rows', ['builder' => $builder])
            @include('datatable::summary', ['builder' => $builder])
        </tk:table>

        @include('datatable::pagination', ['builder' => $builder])
        @include('datatable::export.modal', ['builder' => $builder])
        @include('datatable::import.modal', ['builder' => $builder])
    </div>
@endif
