@if ($builder->hasColumns())
    <div
        class="space-y-4 relative"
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

                if (current === null || current === undefined || current === '' || (Array.isArray(current) && ! current.length)) return

                // '' and [] (not null) so a filter's default value is not put back.
                this.$wire.$set(model, Array.isArray(current) ? [] : '')
            },
            // A column filter can only be reached through its column, so hiding the column clears the filter (left applied, it would silently narrow the table). The table only announces what the user does, so filters that arrive hidden (URL, ->hide()) are left alone.
            columnVisibilityChanged(change) {
                const model = this.columnFilterModels[change.name]

                if (! change.visible && model) this.clearColumnFilter(model)
            },
            ready: false,
            init() {
                this.$nextTick(() => this.table = Alpine.$data(this.$root.querySelector('[data-tallkit-table-container]')))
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
                this.$dispatch('modal-show', { name: {{ Js::from($livewire->dataTableModalName('confirm', $builder)) }} })
            },
        }"
        x-on:table-ready="ready = true"
        x-on:table-column-visibility="columnVisibilityChanged($event.detail)"
    >
        @include('datatable::loading', ['builder' => $builder])
        @include('datatable::header', ['builder' => $builder])
        @include('datatable::search', ['builder' => $builder])

        <tk:table
            :attributes="TALLKit::attributes([
                'container:x-init' => $builder->hasBulkActions()
                    ? str_replace('__STATE_WATCH_PATH__', $builder->name ? 'dataTableStates.' . $builder->name : 'dataTableStates', '$watch(\'$wire.__STATE_WATCH_PATH__\', () => resetSelection())')
                    : null,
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
        </tk:table>

        @include('datatable::pagination', ['builder' => $builder])
        @include('datatable::confirm-modal', ['builder' => $builder])
        @include('datatable::export.modal', ['builder' => $builder])
        @include('datatable::import.modal', ['builder' => $builder])
    </div>
@endif
