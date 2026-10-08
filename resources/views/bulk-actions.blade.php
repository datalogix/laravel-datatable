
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
            :attributes="TALLKit::attributesMerge(['x-bind:colspan' => $builder->hasColumnResizable() ? 'columnColspan()' : null])"
            align="right"
            class="p-2"
        >
            <span x-text="allMatching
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

            @foreach ($builder->bulkActions() as $bulkAction)
                @continue(! $bulkAction->isVisible())
                @php
                    // The selection goes along with the call (deferred $set), which is then left with the table and action
                    // names: what lets wire:target below match this button's call alone.
                    $bulkArguments = Js::from($builder->key) . ', ' . Js::from($bulkAction->name());
                    $bulkSelection = "\$wire.\$set('dataTableBulkRecordKeys', selectedIds, false), \$wire.\$set('dataTableBulkAllMatching', allMatching, false), ";
                    $runBulkAction = "({$bulkSelection}\$wire.runBulkAction({$bulkArguments}))" . ($bulkAction->keepsSelection() ? '' : '.then(() => resetSelection())');
                    $isDanger = Js::from(($bulkAction->attributes()['variant'] ?? null) === 'danger');

                    // Only a confirm()/authorize() closure needs the server to look at the selection first: a fixed
                    // message (or none) is known right here, so asking the server for it would be a wasted request.
                    $bulkClick = $bulkAction->needsRecordsToConfirm()
                        ? "({$bulkSelection}\$wire.getBulkActionConfirmMessage({$bulkArguments})).then((message) => askConfirm(message, () => {$runBulkAction}, {$isDanger}))"
                        : 'askConfirm(' . Js::from($bulkAction->getConfirmMessage(collect())) . ", () => {$runBulkAction}, {$isDanger})";
                    $bulkTarget = "runBulkAction({$bulkArguments})" . ($bulkAction->needsRecordsToConfirm() ? ", getBulkActionConfirmMessage({$bulkArguments})" : '');
                @endphp
                <tk:button
                    :attributes="$bulkAction->attributesBag()"
                    :label="$bulkAction->getLabel()"
                    :icon="$bulkAction->getIcon()"
                    x-on:click="{{ $bulkClick }}"
                    loading
                    {{-- Called through Alpine, so there's no wire:click to infer a target from. --}}
                    wire:target="{{ $bulkTarget }}"
                    size="sm"
                />
            @endforeach

            @if ($builder->canExport())
                @php
                    // Through the export modal, like any export, so the format, columns and separator are the user's
                    // pick: the selected rows, or with "select all" everything the table lists.
                    // The rows and layout go along with the call (deferred $set), which then has the table key as its only
                    // argument: what lets wire:target below match this table's call alone.
                    $exportSelected = "\$wire.\$set('dataTableExportRecordKeys', allMatching ? null : selectedIds, false); "
                        . "\$wire.\$set('dataTableExportColumnOrder', exportLayout ?? [], false); "
                        . '$wire.openDataTableExport(' . Js::from($builder->key) . ')'
                        . ".then(() => \$dispatch('modal-show', { name: " . Js::from($livewire->dataTableModalName('export', $builder)) . ' }))';
                @endphp
                <tk:button
                    x-on:click="{{ $exportSelected }}"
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
