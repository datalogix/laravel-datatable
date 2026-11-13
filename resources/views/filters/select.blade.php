<tk:select
    wire:model.live="{{ $model }}"
    :loading="$loading ?? true"
    loading:wire:target="{{ $loadingTarget ?? $model }}"
    :$attributes
    :$label
    :$value
    :placeholder="$placeholder ?? (isset($filter) ? __('All') : null)"
    :options="$options ?? $filter->selectOptions()"
    :multiple="isset($filter) && method_exists($filter, 'isMultiple') && $filter->isMultiple()"
/>
