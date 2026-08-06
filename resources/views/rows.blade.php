@php
    $columns = $builder->columns();
    $hasActions = $builder->hasActions();
    $hasBulkActions = $builder->hasBulkActions();
    $hasRowExpansion = $builder->hasRowExpansion();
@endphp
<tk:table.rows>
    @forelse ($rows as $row)
        @php $recordKey = $builder->recordKey($row); @endphp
        <tk:table.row data-id="{{ $recordKey }}">
            @if ($hasRowExpansion)
                <tk:table.cell.expanded />
            @endif

            @if ($hasBulkActions)
                <tk:table.cell.selection />
            @endif

            @foreach ($columns as $column)
                <tk:table.cell
                    data-column-key="{{ $column->name() }}"
                    data-hidden="{{ $column->isHidden() ? 'true' : 'false' }}"
                    :attributes="$column->attributesBag()"
                >
                    {!! $column->build($row) !!}
                </tk:table.cell>
            @endforeach

            @if ($hasActions)
                <tk:table.cell align="right">
                    @include('datatable::columns.actions', ['builder' => $builder, 'row' => $row])
                </tk:table.cell>
            @endif
        </tk:table.row>

        @if ($hasRowExpansion)
            <tk:table.row.expanded :colspan="$builder->colspan()">
                {!! $builder->buildRowExpansion($row) !!}
            </tk:table.row.expanded>
        @endif
    @empty
        <tk:table.row>
            <tk:table.cell
                :colspan="$builder->colspan()"
                :label="$builder->getEmptyMessage()"
                align="center"
            />
        </tk:table.row>
    @endforelse
</tk:table.rows>
