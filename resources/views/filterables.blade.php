@if ($builder->hasFilterableColumns())
    {{-- The row goes away with its last visible filter; the empty cells left behind would still take up space. --}}
    <tr {{
        TALLKit::attributesMerge([
            'hidden' => $builder->hasVisibleFilters() ? null : true,
            'x-bind:hidden' => $builder->hasToggleableColumns() ? '! '.Js::from(array_keys($builder->columnFilterModels())).'.some((name) => ! isColumnHidden(name))' : null,
        ])
    }}>
        @if ($builder->isExpandable())
            <td></td>
        @endif

        @if ($builder->hasBulkActions())
            <td>&nbsp;</td>
        @endif

        @foreach ($builder->getColumns() as $column)
            <td {{ TALLKit::attributesMerge(['class' => 'p-3 **:data-tallkit-label:sr-only **:data-tallkit-legend:sr-only'], $builder->columnCellAttributes($column)) }}>
                @if ($column->isFilterable())
                    {!! $column->getFilter()?->render($state, $builder->name) !!}
                @endif
            </td>
        @endforeach

        @if ($builder->hasActions())
            {{-- Pinned to the right edge by the table's own cell, like the actions header and cells. --}}
            <tk:table.cell sticky />
        @endif
    </tr>
@endif
