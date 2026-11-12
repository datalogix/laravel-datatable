@if ($builder->hasSummaries())
    @php
        $summaries = $builder->summaries($state);
        $summaryModel = $builder->query()->getModel();
        $summaryLabels = ['sum' => 'Sum', 'avg' => 'Average', 'min' => 'Minimum', 'max' => 'Maximum', 'count' => 'Count'];
    @endphp
    {{-- Over every row the table lists (search and filters, all pages), not only the page on screen. --}}
    <tk:table.footer>
        <tr data-role="row-summary">
            @if ($builder->isExpandable())
                <td></td>
            @endif

            @if ($builder->hasBulkActions())
                <td></td>
            @endif

            @foreach ($builder->columns() as $column)
                <td {{ TALLKit::attributesMerge(['class' => 'py-3 px-6 align-top'], $builder->columnCellAttributes($column)) }}>
                    @foreach ($column->getSummaries() as $function)
                        <div class="flex gap-1 whitespace-nowrap">
                            <span class="font-normal opacity-70">{{ __($summaryLabels[$function]) }}:</span>
                            <span>{!! $column->formatSummary($function, $summaries[$column->name()][$function] ?? null, $summaryModel) !!}</span>
                        </div>
                    @endforeach
                </td>
            @endforeach

            @if ($builder->hasActions())
                {{-- Pinned to the right edge by the table's own cell, like the actions header and cells. --}}
                <tk:table.cell sticky />
            @endif
        </tr>
    </tk:table.footer>
@endif
