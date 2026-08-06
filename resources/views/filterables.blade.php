@if ($builder->hasFilterableColumns())
    <tr>
        @if ($builder->hasRowExpansion())
            <tk:table.column class="w-0" />
        @endif

        @if ($builder->hasBulkActions())
            <td>&nbsp;</td>
        @endif

        @foreach ($builder->columns() as $column)
            <td class="p-3 **:data-tallkit-label:sr-only">
                @if ($column->isFilterable())
                    {!! $column->filter()?->render($state, $builder->name) !!}
                @endif
            </td>
        @endforeach

        @if ($builder->hasActions())
            <td>&nbsp;</td>
        @endif
    </tr>
@endif
