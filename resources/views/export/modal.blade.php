@if ($builder->isExportable())
    <tk:modal
        name="{{ $livewire->dataTableModalName('export', $builder) }}"
        title="Export"
        subtitle="{{ $livewire->hasDataTableExportJob($builder) ? null : 'Choose which fields to export.' }}"
    >
        <div class="space-y-4">
            @if ($livewire->hasDataTableExportJob($builder))
                @php($status = $livewire->dataTableExportStatus['status'] ?? 'processing')

                {{-- Polls only while the job runs: a finished or failed export has nothing more to report. --}}
                <div @if ($status === 'processing') wire:poll.2s="refreshDataTableExportStatus" @endif>
                    @if ($status === 'processing')
                        <tk:alert type="info" message="Preparing your export in the background..." />
                    @elseif ($status === 'finished')
                        <tk:alert type="success" message="Your export is ready." />

                        <div class="flex gap-2">
                            <tk:button
                                loading
                                wire:target="downloadDataTableExport"
                                label="Download"
                                x-on:click="$wire.downloadDataTableExport().then(() => $dispatch('modal-close', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} }))"
                            />

                            <tk:button
                                loading
                                label="Close"
                                action="resetDataTableExport"
                            />
                        </div>
                    @elseif ($status === 'failed')
                        <tk:alert
                            type="danger"
                            :message="\Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($livewire->dataTableExportStatus, 'The export failed.')"
                        />

                        <tk:button
                            loading
                            label="Close"
                            action="resetDataTableExport"
                        />
                    @endif
                </div>
            @else
                @if ($livewire->dataTableExportRecordKeys !== null)
                    <tk:alert
                        type="info"
                        :message="trans_choice('Only the :count selected row is exported.|Only the :count selected rows are exported.', count($livewire->dataTableExportRecordKeys))"
                    />
                @endif

                <div class="space-y-1">
                    {{-- Only what only()/except() let through: anything else would be ticked and then quietly left out. --}}
                    @foreach ($livewire->dataTableExportColumnsInOrder($builder) as $column)
                        <tk:checkbox
                            wire:model="dataTableExportColumns"
                            :id="$livewire->dataTableModalName('export', $builder) . '-column-' . $column->name()"
                            :value="$column->name()"
                            :checked="$livewire->dataTableExportColumns"
                            :label="$column->label()"
                        />
                    @endforeach
                </div>

                @php($exportFormatOptions = $livewire->availableDataTableExportFormatOptions())

                @if (count($exportFormatOptions) > 1)
                    @include('datatable::filters.select', [
                        'model' => 'dataTableExportFormat',
                        'label' => 'Format',
                        'value' => null,
                        'placeholder' => false,
                        'options' => $exportFormatOptions,
                        'attributes' => TALLKit::attributes(['name' => 'dataTableExportFormat']),
                    ])
                @endif

                {{-- Excel splits a CSV on the separator of its system's language, not of the app: the user knows which. --}}
                @if ($livewire->dataTableExportFormat === 'csv')
                    @include('datatable::filters.select', [
                        'model' => 'dataTableExportDelimiter',
                        'label' => 'Separator',
                        'value' => null,
                        'placeholder' => false,
                        'options' => $livewire->availableDataTableExportDelimiterOptions(),
                        'attributes' => TALLKit::attributes(['name' => 'dataTableExportDelimiter']),
                    ])
                @endif

                <tk:button
                    variant="primary"
                    class="w-full"
                    loading
                    wire:target="exportDataTable"
                    x-bind:disabled="$wire.dataTableExportColumns.length === 0"
                    label="Export"
                    x-on:click="
                        $wire.exportDataTable({{ Js::from($builder->key) }}, $wire.dataTableExportFormat, $wire.dataTableExportRecordKeys, $wire.dataTableExportColumnOrder.filter((name) => $wire.dataTableExportColumns.includes(name)), $wire.dataTableExportDelimiter).then(() => {
                            if ($wire.dataTableExportTable !== {{ Js::from($builder->key) }}) {
                                $dispatch('modal-close', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} })
                            }
                        })
                    "
                />
            @endif
        </div>
    </tk:modal>
@endif
