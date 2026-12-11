@php($multiple = isset($filter) && method_exists($filter, 'isMultiple') && $filter->isMultiple())
@if (isset($filter) && method_exists($filter, 'hasSearchableOptions') && $filter->hasSearchableOptions())
    {{-- SelectFilter::searchableOptions(): a list to search, for long ones. --}}
    <tk:combobox
        wire:model.live="{{ $model }}"
        :$attributes
        :$label
        :$value
        :placeholder="$placeholder ?? __('All')"
        :options="$filter->selectOptions()"
        :$multiple
    />
@else
    <tk:select
        wire:model.live="{{ $model }}"
        :loading="$loading ?? true"
        loading:wire:target="{{ $loadingTarget ?? $model }}"
        :$attributes
        :$label
        :$value
        :placeholder="$placeholder ?? (isset($filter) ? __('All') : null)"
        :options="$options ?? $filter->selectOptions()"
        :$multiple
    />
@endif
