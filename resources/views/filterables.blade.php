@if ($builder->hasFilterableColumns())
    {{-- The row goes away with its last visible filter; the empty cells left behind would still take up space. --}}
    <tr {{
        TALLKit::attributesMerge([
            'hidden' => $builder->hasVisibleFilters() ? null : true,
            'x-bind:hidden' => $builder->hasColumnToggle() ? '! '.Js::from(array_keys($builder->columnFilterModels())).'.some((name) => ! isColumnHidden(name))' : null,
        ])
    }}>
        @if ($builder->hasRowExpansion())
            <tk:table.column class="w-0" />
        @endif

        @if ($builder->hasBulkActions())
            <td>&nbsp;</td>
        @endif

        @foreach ($builder->columns() as $column)
            <td {{ TALLKit::attributesMerge(['class' => 'p-3 **:data-tallkit-label:sr-only'], $builder->columnCellAttributes($column)) }}>
                @if ($column->isFilterable())
                    {!! $column->filter()?->render($state, $builder->name) !!}
                @endif
            </td>
        @endforeach

        @if ($builder->hasActions())
            <td class="tk-table-sticky-column">&nbsp;</td>
        @endif
    </tr>
@endif
