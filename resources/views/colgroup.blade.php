@if ($builder->hasColumnResizable())
    {{-- One col per grid column, so widths hold no matter which row comes first in the table (the bulk actions bar and the filter row sit above the header). --}}
    <tk:table.colgroup>
        @if ($builder->hasRowExpansion())
            <tk:table.col fixed="expand" />
        @endif

        @if ($builder->hasBulkActions())
            <tk:table.col fixed="select" />
        @endif

        @foreach ($builder->columns() as $column)
            <tk:table.col :name="$column->name()" :hidden="$column->isHidden()" />
        @endforeach

        @if ($builder->hasActions())
            <tk:table.col fixed="actions" />
        @endif
    </tk:table.colgroup>
@endif
