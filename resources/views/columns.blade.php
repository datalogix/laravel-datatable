@php
    $draggable = $builder->hasColumnDraggable();
    $resizable = $builder->hasColumnResizable();
    $pinnable = $builder->hasColumnPinnable();
@endphp
<tk:table.columns.row>
    @if ($builder->isExpandable())
        <tk:table.column.expanded />
    @endif

    @if ($builder->hasBulkActions())
        <tk:table.column.select-all />
    @endif

    @php
        // With more than one sort, each sorted header shows its place in them.
        $sortPriorities = count($state->sorts) > 1 ? array_flip(array_keys($state->sorts)) : [];
    @endphp

    @foreach ($builder->columns() as $column)
        {{-- What each column can do is its own call: the table's setting is only the default. The table takes it from here (grip, resize handle, pinning, visibility). --}}
        <tk:table.column
            :name="$column->name()"
            :label="$column->getLabel()"
            :container:tooltip="$column->getDescription()"
            :sortable="$column->isSortable() ? $state->sorts[$column->sortColumn()] ?? true : false"
            :sortableAction="$column->sortAction($builder)"
            :container:suffix="isset($sortPriorities[$column->sortColumn()]) ? (string) ($sortPriorities[$column->sortColumn()] + 1) : null"
            {{-- The button is named by its label alone, so its place in the sorts has to be said there too. --}}
            :container:aria-label="isset($sortPriorities[$column->sortColumn()]) ? __(':label (sort :position)', ['label' => __($column->getLabel()), 'position' => $sortPriorities[$column->sortColumn()] + 1]) : null"
            :draggable="$draggable && $builder->isColumnDraggable($column)"
            :resizable="$resizable && $builder->isColumnResizable($column)"
            :pinnable="$pinnable && $builder->isColumnPinnable($column)"
            :sticky="$column->isSticky() ? 'left' : null"
            :hidden="$column->isHidden()"
        />
    @endforeach

    @if ($builder->hasActions())
        <tk:table.column label="Actions" class="w-0" sticky />
    @endif
</tk:table.columns.row>
