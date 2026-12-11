@php
    $draggable = $builder->hasDraggableColumns();
    $resizable = $builder->hasResizableColumns();
    $pinnable = $builder->hasPinnableColumns();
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

    @foreach ($builder->getColumns() as $column)
        {{-- What each column can do is its own call: the table's setting is only the default. The table takes it from here (grip, resize handle, pinning, visibility). --}}
        <tk:table.column
            :name="$column->getName()"
            :label="$column->getLabel()"
            :container:tooltip="$column->getHeaderTooltip()"
            :sortable="$column->isSortable() ? $state->sorts[$column->getSortColumn()] ?? true : false"
            :sortableAction="$column->getSortAction($builder)"
            :container:suffix="isset($sortPriorities[$column->getSortColumn()]) ? (string) ($sortPriorities[$column->getSortColumn()] + 1) : null"
            {{-- The button is named by its label alone, so its place in the sorts has to be said there too. --}}
            :container:aria-label="isset($sortPriorities[$column->getSortColumn()]) ? __(':label (sort :position)', ['label' => __($column->getLabel()), 'position' => $sortPriorities[$column->getSortColumn()] + 1]) : null"
            :draggable="$draggable && $builder->isColumnDraggable($column)"
            :resizable="$resizable && $builder->isColumnResizable($column)"
            :pinnable="$pinnable && $builder->isColumnPinnable($column)"
            :sticky="$column->isSticky() ? 'left' : null"
            :hidden="$column->isHidden()"
            :toggleable="$builder->isColumnToggleable($column)"
            :align="$column->getAlign()"
        />
    @endforeach

    @if ($builder->hasActions())
        <tk:table.column label="Actions" class="w-0" sticky />
    @endif
</tk:table.columns.row>
