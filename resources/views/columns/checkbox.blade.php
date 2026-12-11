@php $call = $column->isEditable($row) ? $column->getUpdateCall($row, '$event.target.checked') : null; @endphp
{{-- Named by the column's label; disabled where the row can't be changed. --}}
<tk:checkbox
    :checked="(bool) $column->value($row)"
    :disabled="$call === null"
    :aria-label="__($column->getLabel())"
    :attributes="TALLKit::attributesMerge(['wire:change' => $call, 'aria-describedby' => $describedBy ?? null])"
/>
