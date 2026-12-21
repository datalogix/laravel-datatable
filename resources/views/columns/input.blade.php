@php $call = $column->isEditable($row) ? $column->getUpdateCall($row, '$event.target.value') : null; @endphp
{{--
    Saved on change: when the user leaves the field or presses Enter. Esc puts the saved value back (the value the server
    rendered, so leaving the field then changes nothing). Named by the column's label.
--}}
<tk:input
    :type="$column->isNumeric() ? 'number' : 'text'"
    :value="$column->exportValue($row)"
    :placeholder="$column->getPlaceholder($original, $row)"
    :disabled="$call === null"
    :aria-label="__($column->getLabel())"
    :attributes="TALLKit::attributesMerge([
        'wire:change' => $call,
        'x-on:keydown.escape' => $call === null ? null : '$el.value = $el.defaultValue',
        'aria-describedby' => $describedBy ?? null,
    ])"
    size="sm"
/>
