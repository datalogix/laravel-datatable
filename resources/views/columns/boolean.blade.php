@php
    $state = $value === null ? null : (bool) $value;
    $label = match ($state) {
        true => __('Yes'),
        false => __('No'),
        null => null,
    };
@endphp
@if (($icon = $column->getIcon($state)) !== null)
    <tk:icon :name="$icon" :class="$column->getIconClass($state)" :aria-label="$label" />
@endif
