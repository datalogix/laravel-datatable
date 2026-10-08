@if ($builder->canExport())
    <tk:modal
        name="{{ $livewire->dataTableModalName('export', $builder) }}"
        title="Export"
        subtitle="{{ $livewire->hasDataTableExportJob($builder) ? null : 'Choose which fields to export.' }}"
    >
        <div class="space-y-4">
            @if ($livewire->hasDataTableExportJob($builder))
                @php($exportStatus = $livewire->dataTableExportStatus($builder))
                @php($status = $exportStatus['status'] ?? 'processing')
                @php($exportKey = Js::from($builder->key))
                @php($andClose = fn (string $method) => "\$wire.{$method}({$exportKey}).then(() => \$dispatch('modal-close', { name: " . Js::from($livewire->dataTableModalName('export', $builder)) . ' }))')

                {{-- Polls only while the job runs: a finished or failed export has nothing more to report. --}}
                <div @if ($status === 'processing') wire:poll.2s.visible="refreshDataTableExportStatus({{ $exportKey }})" @endif>
                    @if ($status === 'processing')
                        <tk:alert
                            type="info"
                            :message="isset($exportStatus['processed'])
                                ? __(':processed rows exported so far...', ['processed' => $exportStatus['processed']])
                                : __('Preparing your export in the background...')"
                        />

                        <div class="flex justify-between gap-2">
                            {{-- Stops the job itself: it leaves no file behind. --}}
                            <tk:button
                                loading
                                label="Cancel export"
                                variant="danger"
                                wire:target="cancelDataTableExport({{ $exportKey }})"
                                x-on:click="{{ $andClose('cancelDataTableExport') }}"
                            />

                            {{-- Stops waiting, not the job: with no worker running, the modal would otherwise never let go. --}}
                            <tk:button
                                loading
                                label="Close"
                                wire:target="resetDataTableExport({{ $exportKey }})"
                                x-on:click="{{ $andClose('resetDataTableExport') }}"
                            />
                        </div>
                    @elseif ($status === 'finished')
                        <tk:alert type="success" message="Your export is ready." />

                        <div class="flex gap-2">
                            <tk:button
                                loading
                                wire:target="downloadDataTableExport({{ $exportKey }})"
                                label="Download"
                                x-on:click="
                                    $wire.downloadDataTableExport({{ $exportKey }}).then(() => {
                                        if (! $wire.dataTableExportJobs[{{ $exportKey }}]) {
                                            $dispatch('modal-close', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} })
                                        }
                                    })
                                "
                            />

                            <tk:button
                                loading
                                label="Close"
                                wire:target="resetDataTableExport({{ $exportKey }})"
                                x-on:click="{{ $andClose('resetDataTableExport') }}"
                            />
                        </div>
                    @elseif ($status === 'failed')
                        <tk:alert
                            type="danger"
                            :message="\Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($exportStatus, 'The export failed.')"
                        />

                        <tk:button
                            loading
                            label="Close"
                            wire:target="resetDataTableExport({{ $exportKey }})"
                            x-on:click="{{ $andClose('resetDataTableExport') }}"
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
                            :label="$column->getLabel()"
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
                        'attributes' => TALLKit::attributesMerge(['name' => 'dataTableExportFormat']),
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
                        'attributes' => TALLKit::attributesMerge(['name' => 'dataTableExportDelimiter']),
                    ])
                @endif

                <tk:button
                    variant="primary"
                    class="w-full"
                    loading
                    wire:target="runDataTableExport({{ Js::from($builder->key) }})"
                    x-bind:disabled="$wire.dataTableExportColumns.length === 0"
                    label="Export"
                    x-on:click="
                        $wire.runDataTableExport({{ Js::from($builder->key) }}).then(() => {
                            if (! $wire.dataTableExportJobs[{{ Js::from($builder->key) }}]) {
                                $dispatch('modal-close', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} })
                            }
                        })
                    "
                />
            @endif
        </div>
    </tk:modal>
@endif
