<tk:input
    wire:model.live.debounce.300ms="{{ $model }}"
    loading
    loading:wire:target="{{ $loadingTarget ?? $model }}"
    :$attributes
    :$label
    :$value
    :$placeholder
/>
