@php
    $hasColumnsToggle = $builder->hasToggleableColumns();
    $hasColumnLayout = $builder->hasDraggableColumns() || $builder->hasResizableColumns() || $builder->hasPinnableColumns();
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
            <tk:menu.item icon="upload" label="Import" x-on:click="openImport()" />
        @endif

        @if ($hasExport)
            <tk:menu.item icon="download" label="Export" x-on:click="openExport()" />
        @endif

        @if (($hasColumnsToggle || $hasColumnLayout) && ($hasImport || $hasExport))
            <tk:menu.separator />
        @endif

        @if ($hasColumnsToggle)
            <tk:menu.submenu icon="view-column" label="Columns">
                @foreach ($builder->getColumns() as $column)
                    <tk:menu.checkbox
                        keepOpen
                        :label="$column->getLabel()"
                        x-model="visibleColumns[{{ Js::from($column->getName()) }}]"
                    />
                @endforeach
            </tk:menu.submenu>
        @endif

        @if ($hasColumnLayout || $hasColumnsToggle)
            <tk:menu.item icon="refresh" label="Reset columns" x-on:click="columnReset()" />
        @endif
    </tk:button.menu>
@endif
