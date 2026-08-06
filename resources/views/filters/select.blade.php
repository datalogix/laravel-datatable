<tk:select
    wire:model.live="{{ $model }}"
    :$attributes
    :$label
    :$value
    :$placeholder
    :options="$options ?? $filter->getOptions()"
/>
