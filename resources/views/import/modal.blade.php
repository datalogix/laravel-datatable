@if ($builder->canImport())
    @php
        $importStep = $livewire->dataTableImportStep($builder);
        $importKey = Js::from($builder->key);
        // The method, then the modal closes: Close and Cancel leave nothing behind to show.
        $andClose = fn (string $method) => "\$wire.{$method}({$importKey}).then(() => \$dispatch('modal-close', { name: "
            . Js::from($livewire->dataTableModalName('import', $builder)) . ' }))';
    @endphp

    <tk:modal
        name="{{ $livewire->dataTableModalName('import', $builder) }}"
        title="Import"
        :subtitle="match ($importStep) {
            'job' => null,
            'mapping' => 'Match each file column to a table field.',
            default => 'Send a file to start the import.',
        }"
    >
        <div class="space-y-4">
            @if ($importStep === 'job')
                @php($importStatus = $livewire->dataTableImportStatus($builder))
                @php($status = $importStatus['status'] ?? 'processing')

                @if ($status === 'processing')
                    <div wire:poll.2s.visible="refreshDataTableImportStatus({{ $importKey }})">
                        <tk:alert
                            type="info"
                            :message="__(':processed rows processed so far...', ['processed' => $importStatus['processed'] ?? 0])"
                        />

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
                    @if ($importStatus['rolledBack'] ?? false)
                        <tk:alert
                            type="danger"
                            :message="__('Nothing was imported: :errors rows have errors. Fix them and import the file again.', [
                                'errors' => $importStatus['errorCount'] ?? 0,
                            ])"
                        />
                    @else
                        <tk:alert
                            type="success"
                            :message="__(':created created, :updated updated, :errors with errors.', [
                                'created' => $importStatus['created'] ?? 0,
                                'updated' => $importStatus['updated'] ?? 0,
                                'errors' => $importStatus['errorCount'] ?? 0,
                            ])"
                        />
                    @endif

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
                    <tk:alert
                        type="danger"
                        :message="\Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($importStatus, 'The import failed.')"
                    />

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
                />

                <tk:button
                    variant="primary"
                    class="w-full"
                    loading
                    wire:target="prepareDataTableImport({{ $importKey }})"
                    :disabled="! $livewire->hasDataTableImportFile($builder)"
                    label="Next: map columns"
                    action="prepareDataTableImport({{ Js::from($builder->key) }})"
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
                            // Named like its wire:model, so a mapping error is shown under its own select.
                            'attributes' => TALLKit::attributesMerge(['name' => "dataTableImportMapping[{$position}]"]),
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
                        action="runDataTableImport({{ Js::from($builder->key) }})"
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
