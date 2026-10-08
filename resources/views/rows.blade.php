@php

$columns = $builder->columns();
$hasActions = $builder->hasActions();
$hasBulkActions = $builder->hasBulkActions();
$hasRowExpansion = $builder->hasRowExpansion();
$hasPinnableColumns = $builder->hasColumnPinnable();

@endphp
<tk:table.rows>
    @forelse ($rows as $row)
        @php
            $recordKey = $builder->recordKey($row);
            $isExpanded = $hasRowExpansion && $livewire->isDataTableRowExpanded($builder->key, $recordKey);
            $toggleRowCall = 'toggleDataTableRow(' . Js::from($builder->key) . ', ' . Js::from($recordKey) . ')';
            $toggleRow = '$wire.' . $toggleRowCall;
        @endphp
        <tk:table.row
            wire:key="row-{{ $recordKey }}"
            data-id="{{ $recordKey }}"
            {{-- Open or closed as the server knows it, so a request doesn't close an open row. --}}
            :data-expanded="$hasRowExpansion ? ($isExpanded ? 'open' : 'close') : null"
        >
            @if ($hasRowExpansion)
                {{-- The table opens the row at once; the server then builds what goes in it. --}}
                <tk:table.cell.expanded
                    open:x-on:click="{{ $toggleRow }}"
                    close:x-on:click="{{ $toggleRow }}"
                />
            @endif

            @if ($hasBulkActions)
                <tk:table.cell.selection />
            @endif

            @foreach ($columns as $column)
                <tk:table.cell
                    wire:key="cell-{{ $recordKey }}-{{ $column->name() }}"
                    :column="$column->name()"
                    :sticky="$column->isSticky() ? 'left' : null"
                    :pinnable="$hasPinnableColumns && $builder->isColumnPinnable($column)"
                    :hidden="$column->isHidden()"
                    :attributes="$column->attributesBag()"
                >
                    {!! $column->build($row) !!}
                </tk:table.cell>
            @endforeach

            @if ($hasActions)
                <tk:table.cell align="right" sticky>
                    @include('datatable::columns.actions', ['builder' => $builder, 'row' => $row])
                </tk:table.cell>
            @endif
        </tk:table.row>

        @if ($hasRowExpansion)
            <tk:table.row.expanded
                wire:key="row-{{ $recordKey }}-expanded"
                :colspan="$builder->colspan()"
                :attributes="TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasColumnResizable() ? 'columnColspan()' : null])"
            >
                @if ($isExpanded)
                    {!! $builder->buildRowExpansion($row) !!}
                @else
                    {{-- The row opens at once; this fills it until the server has built what goes in it. --}}
                    <div
                        wire:loading.flex
                        wire:target="{{ $toggleRowCall }}"
                        class="justify-center p-2"
                    >
                        <tk:loading :variant="$builder->getLoadingIndicator() ?: true" />
                    </div>
                @endif
            </tk:table.row.expanded>
        @endif
    @empty
        <tk:table.row>
            <tk:table.cell
                :colspan="$builder->colspan()"
                :attributes="TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasColumnResizable() ? 'columnColspan()' : null])"
                :label="$builder->getEmptyMessage()"
                align="center"
            />
        </tk:table.row>
    @endforelse
</tk:table.rows>
