
@if ($builder->hasBulkActions())
    @php
        // "Select all" reaches past this page to everything the table lists, up to the selection limit.
        $pageCount = $rows instanceof \Illuminate\Pagination\LengthAwarePaginator ? count($rows->items()) : 0;
        $matchingCount = $rows instanceof \Illuminate\Pagination\LengthAwarePaginator ? $rows->total() : 0;
        $canSelectAllMatching = $matchingCount > $pageCount
            && ($builder->getMaxSelection() === null || $matchingCount <= $builder->getMaxSelection());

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
            :attributes="TALLKit::attributes(['x-bind:colspan' => $builder->hasColumnResizable() ? 'columnColspan()' : null])"
            align="right"
            class="p-2"
        >
            <span x-text="allMatching
                ? {{ Js::from(trans_choice('All :count results selected', $matchingCount)) }}
                : (selectedIds.length === 1 ? {{ Js::from($selectedOne) }} : {{ Js::from($selectedMany) }}).replace('__COUNT__', selectedIds.length)"
            ></span>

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
                @php
                    $bulkArguments = Js::from($builder->key) . ', ' . Js::from($bulkAction->name()) . ', selectedIds, allMatching';
                    $runBulkAction = "\$wire.runBulkAction({$bulkArguments}).then(resetSelection)";
                    $isDanger = Js::from(($bulkAction->attributes()['variant'] ?? null) === 'danger');

                    // Only a confirm()/authorize() closure needs the server to look at the selection first: a fixed
                    // message (or none) is known right here, so asking the server for it would be a wasted request.
                    $bulkClick = $bulkAction->needsRecordsToConfirm()
                        ? "\$wire.getBulkActionConfirmMessage({$bulkArguments}).then((message) => askConfirm(message, () => {$runBulkAction}, {$isDanger}))"
                        : 'askConfirm(' . Js::from($bulkAction->getConfirmMessage(collect())) . ", () => {$runBulkAction}, {$isDanger})";
                @endphp
                <tk:button
                    :attributes="$bulkAction->attributesBag()"
                    :label="$bulkAction->label()"
                    :icon="$bulkAction->iconName()"
                    x-on:click="{{ $bulkClick }}"
                    loading
                    size="sm"
                />
            @endforeach

            @if ($builder->isExportable() && $builder->exportConfiguration()->authorized($builder))
                @php
                    // Through the export modal, like any export, so the format, columns and separator are the user's
                    // pick: the selected rows, or with "select all" everything the table lists.
                    $exportSelected = '$wire.prepareDataTableExport(' . Js::from($builder->key) . ', allMatching ? null : selectedIds, exportLayout)'
                        . ".then(() => \$dispatch('modal-show', { name: " . Js::from($livewire->dataTableModalName('export', $builder)) . ' }))';
                @endphp
                <tk:button
                    x-on:click="{{ $exportSelected }}"
                    icon="download"
                    label="Export selected"
                    loading
                    wire:target="prepareDataTableExport"
                    size="sm"
                />
            @endif
        </tk:table.column>
    </tr>
@endif
