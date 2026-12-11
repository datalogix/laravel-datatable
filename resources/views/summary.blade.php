@if ($builder->hasSummaries())
    @php
        $summaries = $builder->getSummaryValues($state);
        $summaryModel = $builder->getQuery()->getModel();
        $summaryLabels = ['sum' => 'Sum', 'avg' => 'Average', 'min' => 'Minimum', 'max' => 'Maximum', 'count' => 'Count'];
    @endphp
    {{-- Over every row the table lists (search and filters, all pages), not only the page on screen. --}}
    <tk:table.footer>
        <tk:table.row data-role="row-summary">
            @if ($builder->isExpandable())
                <tk:table.cell />
            @endif

            @if ($builder->hasBulkActions())
                <tk:table.cell />
            @endif

            @foreach ($builder->getColumns() as $column)
                {{-- Tied to its column like the rows' cells: hidden, pinned and resized with it. --}}
                <tk:table.cell
                    :column="$column->getName()"
                    :sticky="$column->isSticky() ? 'left' : null"
                    :pinnable="$builder->isColumnPinnable($column)"
                    :hidden="$column->isHidden()"
                    :toggleable="$builder->isColumnToggleable($column)"
                    :align="$column->getAlign()"
                    class="py-3 align-top"
                >
                    <div class="flex flex-col">
                        @foreach ($column->getSummaries() as $function)
                            <div @class(['flex gap-1 whitespace-nowrap', 'justify-end' => $column->getAlign() === 'right', 'justify-center' => $column->getAlign() === 'center'])>
                                <span class="font-normal opacity-70">{{ __($summaryLabels[$function]) }}:</span>
                                <span>{!! $column->formatSummary($function, $summaries[$column->getName()][$function] ?? null, $summaryModel) !!}</span>
                            </div>
                        @endforeach
                    </div>
                </tk:table.cell>
            @endforeach

            @if ($builder->hasActions())
                {{-- Pinned to the right edge by the table's own cell, like the actions header and cells. --}}
                <tk:table.cell sticky />
            @endif
        </tk:table.row>
    </tk:table.footer>
@endif
