@php

$hasColumnsToggle = $builder->hasColumnToggle();
$hasColumnLayout = $builder->hasColumnDraggable() || $builder->hasColumnResizable() || $builder->hasColumnPinnable();
$hasImport = $builder->isImportable();
$hasExport = $builder->isExportable();

@endphp
@if ($hasColumnsToggle || $hasColumnLayout || $hasImport || $hasExport)
    <tk:button.menu
        animation="none"
        loading
        wire:target="prepareDataTableExport"
    >
        @if ($hasImport)
            <tk:menu.item
                icon="upload"
                label="Import"
                x-on:click="$dispatch('modal-show', { name: {{ Js::from($livewire->dataTableModalName('import', $builder)) }} })"
            />
        @endif

        @if ($hasExport)
            <tk:menu.item
                icon="download"
                label="Export"
                x-on:click="$wire.prepareDataTableExport({{ Js::from($builder->key) }}, null, exportLayout).then(() => $dispatch('modal-show', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} }))"
            />
        @endif

        @if (($hasColumnsToggle || $hasColumnLayout) && ($hasImport || $hasExport))
            <tk:menu.separator />
        @endif

        @if ($hasColumnsToggle)
            <tk:menu.submenu
                icon="columns"
                label="Columns"
            >
                @foreach ($builder->columns() as $column)
                    <tk:menu.checkbox
                        keepOpen
                        :label="$column->label()"
                        x-model="visibleColumns[{{ Js::from($column->name()) }}]"
                    />
                @endforeach
            </tk:menu.submenu>
        @endif

        @if ($hasColumnLayout || $hasColumnsToggle)
            <tk:menu.item
                icon="rotate-ccw"
                label="Reset columns"
                x-on:click="columnReset()"
            />
        @endif
    </tk:button.menu>
@endif
