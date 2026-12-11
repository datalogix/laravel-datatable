{{-- tallkit's date picker on "<filter>", which it sets to "from/to" (DateRangeFilter reads it back as a range). --}}
<tk:date-picker
    wire:model.live="{{ $model }}"
    range
    presets
    :$attributes
    :$label
    :value="$filter->getPickerValue($value)"
    :placeholder="$placeholder"
/>
