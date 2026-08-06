<tr>
    @if ($builder->hasRowExpansion())
        <tk:table.column.expanded />
    @endif

    @if ($builder->hasBulkActions())
        <tk:table.column.select-all />
    @endif

    @foreach ($builder->columns() as $column)
        <tk:table.column
            data-column-key="{{ $column->name() }}"
            data-hidden="{{ $column->isHidden() ? 'true' : 'false' }}"
            :name="$column->name()"
            :label="$column->label()"
            :sortable="$column->isSortable() ? $state->sorts[$column->sortColumn()] ?? true : false"
            :sortableAction="$column->sortAction($builder)"
        />
    @endforeach

    @if ($builder->hasActions())
        <tk:table.column label="Actions" class="w-0" />
    @endif
</tr>
