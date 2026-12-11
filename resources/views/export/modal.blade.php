@if ($builder->canExport())
    @php
        $exportKey = Js::from($builder->key);
        $modalName = $livewire->dataTableModalName('export', $builder);
        // The method, then the modal closes (the table's callAndClose()): Close and Cancel leave nothing behind to show.
        $andClose = fn (string $method) => 'callAndClose('.Js::from($method).", 'export')";
        $hasJob = $livewire->hasDataTableExportJob($builder);
        $exportStatus = $hasJob ? $livewire->dataTableExportStatus($builder) : null;
        $status = $hasJob ? $exportStatus['status'] ?? 'processing' : null;
        $statusMessage = match ($status) {
            'processing' => __('Preparing your export in the background...'),
            'finished' => __('Your export is ready.'),
            'failed' => \Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($exportStatus, 'The export failed.'),
            default => '',
        };
    @endphp

    <tk:modal
        name="{{ $modalName }}"
        title="Export"
        :subtitle="match (true) {
            ! $hasJob => 'Choose which fields to export.',
            $status === 'processing' => 'The export runs in the background.',
            default => null,
        }"
    >
        <div class="space-y-4">
            {{-- Always rendered, so a screen reader hears each change of the job's status: the alerts below don't
                 speak, or every progress poll would be read out. --}}
            <div role="status" class="sr-only">{{ $statusMessage }}</div>

            @if ($hasJob)
                <div>
                    @if ($status === 'processing')
                        {{-- Polls only while the job runs, for its progress alone: the table renders again once it stops. --}}
                        <div
                            wire:key="datatable-export-poll-{{ $builder->key }}"
                            x-data="{{ \Datalogix\DataTable\Support\JobPoller::xData('pollDataTableExportStatus', $builder->key, \Datalogix\DataTable\Support\JobPoller::progressMessage('export', $exportStatus)) }}"
                            class="space-y-4"
                        >
                            <tk:alert type="info" role="none" aria-live="off">
                                <span x-text="jobMessage">{{ \Datalogix\DataTable\Support\JobPoller::progressMessage('export', $exportStatus) }}</span>
                            </tk:alert>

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
                        </div>
                    @elseif ($status === 'finished')
                        <tk:alert type="success" role="none" aria-live="off" message="Your export is ready." />

                        <div class="flex gap-2">
                            <tk:button
                                loading
                                wire:target="downloadDataTableExport({{ $exportKey }})"
                                label="Download"
                                x-on:click="
                                    $wire.downloadDataTableExport({{ $exportKey }}).then(() => {
                                        if (! $wire.dataTableExportJobs[{{ $exportKey }}]) {
                                            $dispatch('tallkit:modal-close', { name: {{ Js::from($modalName) }} })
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
                        <tk:alert type="danger" role="none" aria-live="off" :message="$statusMessage" />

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

                {{-- Only what only()/except() let through: anything else would be ticked and then quietly left out. --}}
                <tk:checkbox.group
                    wire:model="dataTableExportColumns"
                    label="Columns"
                    :options="collect($livewire->dataTableExportColumnsInOrder($builder))
                        ->mapWithKeys(fn ($column) => [$column->getName() => $column->getLabel()])
                        ->all()"
                />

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

                {{-- A refused export (its error is under the columns) keeps the modal open. $wire is kept first: a queued export
                     removes this button, and $wire can't find the component from a removed element. --}}
                <tk:button
                    variant="primary"
                    class="w-full"
                    loading
                    wire:target="runDataTableExport({{ $exportKey }})"
                    x-bind:disabled="$wire.dataTableExportColumns.length === 0"
                    label="Export"
                    x-on:click="
                        const wire = $wire

                        wire.runDataTableExport({{ $exportKey }}).then(() => {
                            if (! wire.$errors.any() && ! wire.dataTableExportJobs[{{ $exportKey }}]) {
                                $dispatch('tallkit:modal-close', { name: {{ Js::from($modalName) }} })
                            }
                        })
                    "
                />
            @endif
        </div>
    </tk:modal>
@endif
