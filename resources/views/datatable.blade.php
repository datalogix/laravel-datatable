@if ($builder->hasColumns())
    <div
        {{-- An x-data of the tag's own would come first and win over this one, which the whole table needs. --}}
        {{ $attributes->except('x-data')->class('relative space-y-4') }}
        x-data="{
            // The columns (order, widths, visibility, pins) belong to the table component, which sits inside this one: this is the way to it for what is outside of it, the settings menu.
            table: null,
            get visibleColumns() {
                return this.table?.columnVisibility ?? {}
            },
            columnReset() {
                this.table?.columnReset()
            },
            // The columns the user sees, in the order they see them: what an export starts from.
            get exportLayout() {
                return this.table ? this.table.columnOrder.filter((name) => this.table.columnVisibility[name] !== false) : null
            },
            columnFilterModels: {{ Js::from($builder->columnFilterModels()) }},
            clearColumnFilter(model) {
                const current = this.$wire.$get(model)
                const isEmpty = (value) => value === null || value === undefined || value === '' || (typeof value === 'object' && Object.values(value).every(isEmpty))

                if (isEmpty(current)) return

                // '', [] or a range with both ends '' (not null) so a filter's default value is not put back. A range
                // keeps its ends: its inputs write into them, which they can't do in a string or an empty array.
                this.$wire.$set(model, Array.isArray(current) ? [] : (typeof current === 'object' ? Object.fromEntries(Object.keys(current).map((end) => [end, ''])) : ''))
            },
            // A column filter can only be reached through its column, so hiding the column clears the filter (left applied, it would silently narrow the table). The table only announces what the user does, so filters that arrive hidden (URL, ->hide()) are left alone.
            columnVisibilityChanged(change) {
                const model = this.columnFilterModels[change.name]

                if (! change.visible && model) this.clearColumnFilter(model)
            },
            ready: false,
            init() {
                // Without selection, expansion or column features the table has no x-data, and Alpine.$data() would hand back this very scope.
                this.$nextTick(() => {
                    const container = this.$root.querySelector('[data-tallkit-table-container]')

                    this.table = container?.hasAttribute('x-data') ? Alpine.$data(container) : null
                })
            },
            confirmMessage: null,
            confirmCallback: null,
            confirmDanger: false,
            askConfirm(message, callback, danger = false) {
                if (! message) {
                    callback()
                    return
                }

                this.confirmMessage = message
                this.confirmCallback = callback
                this.confirmDanger = danger
                this.$dispatch('tallkit:modal-show', { name: {{ Js::from($livewire->dataTableModalName('confirm', $builder)) }} })
            },
        }"
        {{-- .stop: a data table nested in an expanded row announces its own table to itself only. --}}
        x-on:table-ready.stop="ready = true"
        x-on:table-column-visibility.stop="columnVisibilityChanged($event.detail)"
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
            ], $builder->attributesBag())"
            :row-selection="$builder->hasBulkActions()"
            :draggable="$builder->hasColumnDraggable()"
            :resizable="$builder->hasColumnResizable()"
            :toggleable="$builder->hasColumnToggle()"
            :pinnable="$builder->hasColumnPinnable()"
            :persist="$livewire->dataTableStorageKey($builder)"
            :column-max-min-width="$builder->getColumnMaxMinWidth() ?? 0"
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
        @include('datatable::confirm-modal', ['builder' => $builder])
        @include('datatable::export.modal', ['builder' => $builder])
        @include('datatable::import.modal', ['builder' => $builder])
    </div>
@endif
