@if ($builder->isImportable())
    @php($importStep = $livewire->dataTableImportStep($builder))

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
                @php($status = $livewire->dataTableImportStatus['status'] ?? 'processing')

                @if ($status === 'processing')
                    <div wire:poll.2s="refreshDataTableImportStatus">
                        <tk:alert
                            type="info"
                            :message="__(':processed rows processed so far...', ['processed' => $livewire->dataTableImportStatus['processed'] ?? 0])"
                        />
                    </div>
                @elseif ($status === 'finished')
                    @if ($livewire->dataTableImportStatus['rolledBack'] ?? false)
                        <tk:alert
                            type="danger"
                            :message="__('Nothing was imported: :errors rows have errors. Fix them and import the file again.', [
                                'errors' => $livewire->dataTableImportStatus['errorCount'] ?? 0,
                            ])"
                        />
                    @else
                        <tk:alert
                            type="success"
                            :message="__(':created created, :updated updated, :errors with errors.', [
                                'created' => $livewire->dataTableImportStatus['created'] ?? 0,
                                'updated' => $livewire->dataTableImportStatus['updated'] ?? 0,
                                'errors' => $livewire->dataTableImportStatus['errorCount'] ?? 0,
                            ])"
                        />
                    @endif

                    <div class="flex justify-between gap-2">
                        @if (! empty($livewire->dataTableImportStatus['errorReportPath']))
                            <tk:button
                                loading
                                wire:target="downloadDataTableImportErrors"
                                label="Download error report"
                                action="downloadDataTableImportErrors"
                            />
                        @endif

                        <tk:button
                            loading
                            label="Reset"
                            action="resetDataTableImport"
                        />
                    </div>
                @elseif ($status === 'failed')
                    <tk:alert
                        type="danger"
                        :message="\Datalogix\DataTable\Support\DataTableStatusStore::failureMessage($livewire->dataTableImportStatus, 'The import failed.')"
                    />

                    <tk:button
                        loading
                        label="Reset"
                        action="resetDataTableImport"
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
                    wire:target="prepareDataTableImport"
                    :disabled="! $livewire->dataTableImportFile"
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
                            'options' => collect($livewire->dataTableImportFields)->pluck('label', 'name')->all(),
                            // Named like its wire:model, so a mapping error is shown under its own select.
                            'attributes' => TALLKit::attributes(['name' => "dataTableImportMapping[{$position}]"]),
                        ])
                    @endforeach
                </div>

                <div class="flex justify-between gap-2">
                    <tk:button
                        variant="primary"
                        loading
                        wire:target="runDataTableImport"
                        :disabled="collect($livewire->dataTableImportMapping)->filter()->isEmpty() || collect($livewire->dataTableImportMapping)->filter()->duplicates()->isNotEmpty()"
                        label="Run import"
                        action="runDataTableImport({{ Js::from($builder->key) }})"
                    />

                    <tk:button
                        loading
                        label="Cancel"
                        action="resetDataTableImport"
                    />
                </div>
            @endif
        </div>
    </tk:modal>
@endif
