@php
    $columns = $builder->getColumns();
    $hasActions = $builder->hasActions();
    $hasBulkActions = $builder->hasBulkActions();
    $isExpandable = $builder->isExpandable();
    $hasPinnableColumns = $builder->hasPinnableColumns();
@endphp
<tk:table.rows>
    @forelse ($rows as $row)
        @php
            $recordKey = $builder->recordKey($row);
            $isExpanded = $isExpandable && $livewire->isDataTableRowExpanded($builder->key, $recordKey);
            $toggleRowCall = 'toggleDataTableRow('.Js::from($builder->key).', '.Js::from($recordKey).')';
            $toggleRow = '$wire.'.$toggleRowCall;
        @endphp
        <tk:table.row
            wire:key="row-{{ $recordKey }}"
            data-id="{{ $recordKey }}"
            {{-- Open or closed as the server knows it, so a request doesn't close an open row. --}}
            :data-expanded="$isExpandable ? ($isExpanded ? 'open' : 'close') : null"
            :attributes="$builder->rowAttributesFor($row)"
        >
            @if ($isExpandable)
                {{-- The table opens the row at once; the server then builds what goes in it. --}}
                <tk:table.cell.expanded button:x-on:click="{{ $toggleRow }}" />
            @endif

            @if ($hasBulkActions)
                <tk:table.cell.selection />
            @endif

            @foreach ($columns as $column)
                <tk:table.cell
                    wire:key="cell-{{ $recordKey }}-{{ $column->getName() }}"
                    :column="$column->getName()"
                    :sticky="$column->isSticky() ? 'left' : null"
                    :pinnable="$hasPinnableColumns && $builder->isColumnPinnable($column)"
                    :hidden="$column->isHidden()"
                    :toggleable="$builder->isColumnToggleable($column)"
                    :align="$column->getAlign()"
                    :attributes="$column->getCellAttributesBag($row)"
                >
                    @if ($column instanceof \Datalogix\DataTable\Columns\EditableColumn && $column->isEditable($row) && ($cell = $column->getCellKey($row)) !== null)
                        {{--
                            A refused change goes back to the saved value (the table's cellRefused() finds the cell by data-datatable-cell),
                            with the reason under it, which the field names as its description (aria-describedby, $describedBy in the column's view).
                            While a change saves, Livewire marks its field data-loading: the cell takes no other click and pulses.
                        --}}
                        @php $cellError = $livewire->getErrorBag()->first($cell); @endphp
                        @php $cellErrorId = $cellError === '' ? null : 'datatable-error-'.md5($cell); @endphp
                        <div
                            class="has-[[data-loading]]:pointer-events-none has-[[data-loading]]:animate-pulse"
                            data-datatable-cell="{{ $cell }}"
                        >
                            {!! $column->build($row, ['describedBy' => $cellErrorId]) !!}

                            @if ($cellErrorId !== null)
                                {{-- As wide as the field above it (w-0 min-w-full), wrapped there: a long message doesn't widen the column. --}}
                                <p
                                    id="{{ $cellErrorId }}"
                                    role="alert"
                                    class="mt-1 w-0 min-w-full text-xs whitespace-normal text-red-600 dark:text-red-400"
                                >
                                    {{ $cellError }}
                                </p>
                            @endif
                        </div>
                    @else
                        {!! $column->build($row) !!}
                    @endif
                </tk:table.cell>
            @endforeach

            @if ($hasActions)
                <tk:table.cell align="right" sticky>
                    @include('datatable::columns.actions', ['builder' => $builder, 'row' => $row])
                </tk:table.cell>
            @endif
        </tk:table.row>

        @if ($isExpandable)
            <tk:table.row.expanded
                wire:key="row-{{ $recordKey }}-expanded"
                :colspan="$builder->colspan()"
                :attributes="TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasResizableColumns() ? 'columnColspan()' : null])"
            >
                @if ($isExpanded)
                    {!! $builder->buildRowExpansion($row) !!}
                @else
                    {{-- The row opens at once; this fills it until the server has built what goes in it. --}}
                    <div wire:loading.flex wire:target="{{ $toggleRowCall }}" class="justify-center p-2">
                        <tk:loading :variant="$builder->getLoading() ?: true" />
                    </div>
                @endif
            </tk:table.row.expanded>
        @endif
    @empty
        @php
            $isFiltered = $builder->isFiltered($state);
            // The app's own markup, from <x-slot:empty> or <x-slot:empty-search>.
            $emptySlot = $isFiltered ? $emptySearch ?? null : $empty ?? null;
            $emptyCell = TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasResizableColumns() ? 'columnColspan()' : null]);
        @endphp
        @if ($emptySlot?->isNotEmpty())
            {{-- data-role: tallkit leaves the empty state out of the rows' hover. --}}
            <tk:table.row data-role="no-records">
                <tk:table.cell :colspan="$builder->colspan()" :attributes="$emptyCell" align="center">
                    {{ $emptySlot }}
                </tk:table.cell>
            </tk:table.row>
        @elseif ($isFiltered)
            <tk:table.row.no-records
                :colspan="$builder->colspan()"
                :attributes="$emptyCell"
                empty:icon="filter-off-outline"
                empty:size="sm"
            >
                {{ __($builder->getEmptySearchMessage()) }}

                <x-slot:actions>
                    <tk:button
                        size="sm"
                        icon="filter-off-outline"
                        label="Clear filters"
                        wire:click="resetDataTableState({{ Js::from($builder->key) }})"
                    />
                </x-slot:actions>
            </tk:table.row.no-records>
        @else
            <tk:table.row.no-records :colspan="$builder->colspan()" :attributes="$emptyCell" empty:size="sm">
                {{ __($builder->getEmptyMessage()) }}
            </tk:table.row.no-records>
        @endif
    @endforelse
</tk:table.rows>
