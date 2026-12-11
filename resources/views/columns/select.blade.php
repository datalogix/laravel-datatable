@if ($column->hasSearchableOptions())
    @php $call = $column->isEditable($row) ? $column->getUpdateCall($row, '$event.detail.value') : null; @endphp
    @php $saved = $column->getSelected($column->value($row)) ?? ''; @endphp
    {{--
        searchableOptions(): the combobox says what was picked with a "picked" event on its field, which gets the tag's
        attributes (wire:, so the field is data-loading while it saves). It keeps its own state (wire:ignore): keyed by
        the saved value and by a refusal, it is drawn again once a change is saved or refused (with its aria-describedby),
        and it carries the saved value for a refused change to go back to (a hidden field's value is its default too).
        No clear button: the column doesn't take an empty value.
    --}}
    <tk:combobox
        :options="$column->selectOptions()"
        :value="$saved === '' ? null : $saved"
        :disabled="$call === null"
        :aria-label="__($column->getLabel())"
        :attributes="TALLKit::attributesMerge([
            'wire:picked' => $call,
            'data-datatable-saved' => $call === null ? null : $saved,
            'wire:key' => $call === null ? null : $column->getCellKey($row).'.'.md5($saved).(isset($describedBy) ? '.refused' : ''),
        ])"
        combobox:class="min-w-40"
        popover:class="min-w-max"
        selected-clear:class="hidden"
        :trigger:aria-describedby="$describedBy ?? null"
        size="sm"
    />
@else
    @php $call = $column->isEditable($row) ? $column->getUpdateCall($row, '$event.target.value') : null; @endphp
    {{-- Named by the column's label; disabled where the row can't be changed. --}}
    <tk:select
        :options="$column->selectOptions()"
        :value="$column->getSelected($column->value($row))"
        :disabled="$call === null"
        :aria-label="__($column->getLabel())"
        :attributes="TALLKit::attributesMerge(['wire:change' => $call, 'aria-describedby' => $describedBy ?? null])"
        class="min-w-28"
        size="sm"
    />
@endif
