@php

$hasColumnsToggle = $builder->hasColumnToggle();
$hasColumnLayout = $builder->hasColumnDraggable() || $builder->hasColumnResizable() || $builder->hasColumnPinnable();
$hasImport = $builder->canImport();
$hasExport = $builder->canExport();

@endphp
@if ($hasColumnsToggle || $hasColumnLayout || $hasImport || $hasExport)
    <tk:button.menu
        animation="none"
        tooltip="Settings"
        loading
        wire:target="openDataTableExport({{ Js::from($builder->key) }}),openDataTableImport({{ Js::from($builder->key) }})"
    >
        @if ($hasImport)
            <tk:menu.item
                icon="upload"
                label="Import"
                x-on:click="$wire.openDataTableImport({{ Js::from($builder->key) }}).then(() => $dispatch('modal-show', { name: {{ Js::from($livewire->dataTableModalName('import', $builder)) }} }))"
            />
        @endif

        @if ($hasExport)
            <tk:menu.item
                icon="download"
                label="Export"
                x-on:click="$wire.$set('dataTableExportRecordKeys', null, false); $wire.$set('dataTableExportColumnOrder', exportLayout ?? [], false); $wire.openDataTableExport({{ Js::from($builder->key) }}).then(() => $dispatch('modal-show', { name: {{ Js::from($livewire->dataTableModalName('export', $builder)) }} }))"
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
                        :label="$column->getLabel()"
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
