
@if ($builder->hasBulkActions())
    <tr
        x-show="selectedIds.length > 0"
        x-cloak
    >
        <tk:table.column
            :colspan="$builder->colspan()"
            align="right"
            class="p-2"
        >
            <span x-text="selectedIds.length === 1
                ? {{ Js::from(trans_choice(':count selected', 1)) }}
                : {{ Js::from(trans_choice(':count selected', 2)) }}.replace(2, selectedIds.length)"
            ></span>

            @foreach ($builder->bulkActions() as $bulkAction)
                <tk:button
                    :attributes="$bulkAction->attributesBag()"
                    :label="$bulkAction->label()"
                    :icon="$bulkAction->iconName()"
                    x-on:click="
                        $wire.getBulkActionConfirmMessage({{ Js::from($builder->key) }}, {{ Js::from($bulkAction->name()) }}, selectedIds).then((message) => {
                            if (message && !confirm(message)) {
                                return
                            }

                            $wire.runBulkAction({{ Js::from($builder->key) }}, {{ Js::from($bulkAction->name()) }}, selectedIds).then(resetSelection)
                        })
                    "
                    loading
                    size="sm"
                />
            @endforeach
        </tk:table.column>
    </tr>
@endif
