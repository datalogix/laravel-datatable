@if ($builder->hasBulkActions())
    @php
        // "Select all" reaches past this page to everything the table lists, up to the selection limit.
        $pageCount = $rows instanceof \Illuminate\Pagination\LengthAwarePaginator ? count($rows->items()) : 0;
        $matchingCount = $rows instanceof \Illuminate\Pagination\LengthAwarePaginator ? $rows->total() : 0;
        $canSelectAllMatching = $matchingCount > $pageCount
            && ($builder->getMaxSelection() === null || $matchingCount <= $builder->getMaxSelection());
        // Too many to select them all: said, instead of the button just not being there.
        $selectAllTooMany = $matchingCount > $pageCount && ! $canSelectAllMatching;

        // The count goes in on the client, into a translated text whose :count is left as a marker for it.
        $selectedOne = trans_choice(':count selected', 1, ['count' => '__COUNT__']);
        $selectedMany = trans_choice(':count selected', 2, ['count' => '__COUNT__']);
    @endphp
    <tr
        x-show="selectedIds.length > 0"
        x-cloak
        x-data="{ allMatching: false }"
        x-effect="if (selectedIds.length < {{ Js::from($pageCount) }}) allMatching = false"
    >
        <tk:table.column
            :colspan="$builder->colspan()"
            :attributes="TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasResizableColumns() ? 'columnColspan()' : null])"
            align="right"
            class="p-2"
        >
            <span
                role="status"
                x-text="allMatching
                ? {{ Js::from(trans_choice('All :count results selected', $matchingCount)) }}
                : (selectedIds.length === 1 ? {{ Js::from($selectedOne) }} : {{ Js::from($selectedMany) }}).replace('__COUNT__', selectedIds.length)"
            ></span>

            @if ($selectAllTooMany)
                <span
                    x-show="selectedIds.length === {{ Js::from($pageCount) }}"
                    class="text-sm text-zinc-500"
                >{{ __('The :count results can\'t all be selected at once: at most :max can.', ['count' => $matchingCount, 'max' => $builder->getMaxSelection()]) }}</span>
            @endif

            @if ($canSelectAllMatching)
                <tk:button
                    x-show="! allMatching && selectedIds.length === {{ Js::from($pageCount) }}"
                    x-on:click="allMatching = true"
                    :label="trans_choice('Select all :count results', $matchingCount)"
                    variant="none"
                    size="sm"
                />
            @endif

            @foreach ($builder->getVisibleBulkActions() as $bulkAction)
                @php
                    // The table's runBulkAction(): a fixed confirm message (or none) is known right here, a confirm()/authorize()
                    // closure is asked of the server with the selection.
                    $bulkArguments = Js::from($builder->key).', '.Js::from($bulkAction->getName());
                    $bulkOptions = collect($bulkAction->needsRecordsToConfirm()
                        ? ['resolveConfirm' => true]
                        : ['confirm' => $bulkAction->getConfirmMessage(collect())])
                        ->merge(['danger' => $bulkAction->isDanger(), 'keepSelection' => $bulkAction->shouldKeepSelection()])
                        ->map(fn ($value, $option) => $option.': '.Js::from($value))
                        ->implode(', ');
                    $bulkTarget = "runDataTableBulkAction({$bulkArguments})".($bulkAction->needsRecordsToConfirm() ? ", resolveDataTableBulkConfirmMessage({$bulkArguments})" : '');
                @endphp
                <tk:button
                    :attributes="$bulkAction->getAttributesBag()"
                    :label="$bulkAction->getLabel()"
                    :icon="$bulkAction->getIcon()"
                    x-on:click="runBulkAction({{ Js::from($bulkAction->getName()) }}, { selectedIds, allMatching, {{ $bulkOptions }} })"
                    loading
                    {{-- Called through Alpine, so there's no wire:click to infer a target from. --}}
                    wire:target="{{ $bulkTarget }}"
                    size="sm"
                />
            @endforeach

            @if ($builder->canExport())
                {{-- Through the export modal, like any export, so the format, columns and separator are the user's pick: the selected rows, or with "select all" everything the table lists. --}}
                <tk:button
                    x-on:click="openExport(allMatching ? null : selectedIds)"
                    icon="download"
                    label="Export selected"
                    loading
                    wire:target="openDataTableExport({{ Js::from($builder->key) }})"
                    size="sm"
                />
            @endif
        </tk:table.column>
    </tr>
@endif
