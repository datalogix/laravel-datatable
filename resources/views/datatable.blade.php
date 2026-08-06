@if ($builder->hasColumns())
    <div class="space-y-4 relative">
        @include('datatable::loading', ['builder' => $builder])
        @include('datatable::header')
        @include('datatable::search', ['builder' => $builder])

        <tk:table
            :attributes="$builder->attributesBag()->merge($builder->hasBulkActions() ? [
                'container:x-init' => str_replace('__STATE_WATCH_PATH__', $builder->name ? 'dataTableStates.' . $builder->name : 'dataTableStates', '$watch(\'$wire.__STATE_WATCH_PATH__\', () => resetSelection())')
            ] : [], escape: false)"
            :row-selection="$builder->hasBulkActions()"
        >
            <tk:table.columns>
                @include('datatable::bulk-actions', ['builder' => $builder])
                @include('datatable::filterables', ['builder' => $builder])
                @include('datatable::columns', ['builder' => $builder])
            </tk:table.columns>
            @include('datatable::rows', ['builder' => $builder])
        </tk:table>

        @include('datatable::pagination', ['builder' => $builder])
    </div>
@endif
