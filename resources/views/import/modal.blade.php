@if ($builder->canImport())
    @php
        $importStep = $livewire->dataTableImportStep($builder);
        $importKey = Js::from($builder->key);
        // The method, then the modal closes (the table's callAndClose()): Close and Cancel leave nothing behind to show.
        $andClose = fn (string $method) => 'callAndClose('.Js::from($method).", 'import')";
        $importStatus = $importStep === 'job' ? $livewire->dataTableImportStatus($builder) : null;
        $status = $importStep === 'job' ? $importStatus['status'] ?? 'processing' : null;
        $statusMessage = match ($status) {
            'processing' => __('The import runs in the background.'),
            'finished' => ($importStatus['rolledBack'] ?? false)
                ? trans_choice(
                    'Nothing was imported: :count row has errors. Fix it and import the file again.|Nothing was imported: :count rows have errors. Fix them and import the file again.',
                    $importStatus['errorCount'] ?? 0,
                    ['count' => TALLKit::formatNumber($importStatus['errorCount'] ?? 0)],
                )
                : __(':created created, :updated updated, :errors with errors.', [
                    'created' => TALLKit::formatNumber($importStatus['created'] ?? 0),
                    'updated' => TALLKit::formatNumber($importStatus['updated'] ?? 0),
                    'errors' => TALLKit::formatNumber($importStatus['errorCount'] ?? 0),
                ]),
            'failed' => \Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($importStatus, 'The import failed.'),
            default => '',
        };
    @endphp

    <tk:modal
        name="{{ $livewire->dataTableModalName('import', $builder) }}"
        title="Import"
        :subtitle="match ($importStep) {
            'job' => $status === 'processing' ? 'The import runs in the background.' : null,
            'mapping' => 'Match each file column to a table field.',
            default => 'Send a file to start the import.',
        }"
    >
        <div class="space-y-4">
            {{-- Always rendered, so a screen reader hears each change of the job's status: the alerts below don't
                 speak, or every progress poll would be read out. --}}
            <div role="status" class="sr-only">{{ $statusMessage }}</div>

            @if ($importStep === 'job')
                @if ($status === 'processing')
                    {{-- Polls only while the job runs, for its progress alone: the table renders again once it stops. --}}
                    <div
                        wire:key="datatable-import-poll-{{ $builder->key }}"
                        x-data="{{ \Datalogix\DataTable\Support\JobPoller::xData('pollDataTableImportStatus', $builder->key, \Datalogix\DataTable\Support\JobPoller::progressMessage('import', $importStatus)) }}"
                    >
                        <tk:alert type="info" role="none" aria-live="off">
                            <span x-text="jobMessage">{{ \Datalogix\DataTable\Support\JobPoller::progressMessage('import', $importStatus) }}</span>
                        </tk:alert>

                        <div class="flex justify-between gap-2">
                            {{-- Stops the job itself, at its next chunk. --}}
                            <tk:button
                                loading
                                wire:target="cancelDataTableImport({{ $importKey }})"
                                label="Cancel import"
                                variant="danger"
                                x-on:click="{{ $andClose('cancelDataTableImport') }}"
                            />

                            {{-- Stops waiting, not the job: with no worker running, the modal would otherwise never let go. --}}
                            <tk:button
                                loading
                                wire:target="resetDataTableImport({{ $importKey }})"
                                label="Close"
                                x-on:click="{{ $andClose('resetDataTableImport') }}"
                            />
                        </div>
                    </div>
                @elseif ($status === 'finished')
                    <tk:alert
                        :type="($importStatus['rolledBack'] ?? false) ? 'danger' : 'success'"
                        role="none"
                        aria-live="off"
                        :message="$statusMessage"
                    />

                    @if ($importStatus['errorReportGone'] ?? false)
                        <tk:alert type="warning" message="The error report is no longer available." />
                    @endif

                    <div class="flex justify-between gap-2">
                        @if (! empty($importStatus['errorReportPath']))
                            <tk:button
                                loading
                                wire:target="downloadDataTableImportErrors({{ $importKey }})"
                                label="Download error report"
                                x-on:click="$wire.downloadDataTableImportErrors({{ $importKey }})"
                            />
                        @endif

                        <tk:button
                            loading
                            wire:target="resetDataTableImport({{ $importKey }})"
                            label="Close"
                            x-on:click="{{ $andClose('resetDataTableImport') }}"
                        />
                    </div>
                @elseif ($status === 'failed')
                    <tk:alert type="danger" role="none" aria-live="off" :message="$statusMessage" />

                    <tk:button
                        loading
                        wire:target="resetDataTableImport({{ $importKey }})"
                        label="Close"
                        x-on:click="{{ $andClose('resetDataTableImport') }}"
                    />
                @endif
            @elseif ($importStep === 'upload')
                @php($importFormats = $livewire->availableDataTableImportFormatOptions())

                <tk:upload
                    wire:model="dataTableImportFile"
                    dropzone:container:class="w-full"
                    :label="__('Upload a :formats file.', ['formats' => implode(' '.__('or').' ', $importFormats)])"
                    :accept="collect(array_keys($importFormats))->map(fn (string $format) => '.'.$format)->implode(',')"
                    {{-- The limit prepareDataTableImport() enforces, for the hint under the field (tallkit's own otherwise). --}}
                    :max-size="(int) config('datatable.import.max_file_size', 10240)"
                />

                <tk:button
                    variant="primary"
                    class="w-full"
                    loading
                    wire:target="prepareDataTableImport({{ $importKey }})"
                    :disabled="! $livewire->hasDataTableImportFile($builder)"
                    label="Next: map columns"
                    action="prepareDataTableImport({{ $importKey }})"
                />
            @else
                @error('dataTableImportMapping')
                    <tk:alert type="danger" :message="$message" />
                @enderror

                <div class="space-y-2">
                    @foreach ($livewire->dataTableImportHeader as $position => $header)
                        @include('datatable::filters.select', [
                            'model' => "dataTableImportMapping.{$position}",
                            'label' => $header,
                            'value' => null,
                            'placeholder' => 'Ignore',
                            'options' => collect($livewire->dataTableImportFields)->mapWithKeys(fn (array $field) => [
                                $field['name'] => ($field['required'] ?? false) ? __(':label (required)', ['label' => __($field['label'])]) : $field['label'],
                            ])->all(),
                            'attributes' => TALLKit::attributesMerge([
                                // Named like its wire:model, so a mapping error is shown under its own select.
                                'name' => "dataTableImportMapping[{$position}]",
                                // The header as written in the file: tk:select would translate a plain string label.
                                'label:label' => new \Illuminate\Support\HtmlString(e($header)),
                            ]),
                        ])
                    @endforeach
                </div>

                <div class="flex justify-between gap-2">
                    <tk:button
                        variant="primary"
                        loading
                        wire:target="runDataTableImport({{ $importKey }})"
                        :disabled="collect($livewire->dataTableImportMapping)->filter()->isEmpty() || collect($livewire->dataTableImportMapping)->filter()->duplicates()->isNotEmpty()"
                        label="Run import"
                        action="runDataTableImport({{ $importKey }})"
                    />

                    <tk:button
                        loading
                        wire:target="resetDataTableImport({{ $importKey }})"
                        label="Cancel"
                        x-on:click="{{ $andClose('resetDataTableImport') }}"
                    />
                </div>
            @endif
        </div>
    </tk:modal>
@endif
