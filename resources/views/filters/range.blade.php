{{-- Two inputs bound to "<filter>.from" and "<filter>.to": either end may be left empty. --}}
<div class="flex items-end gap-2" role="group" aria-label="{{ __($label) }}">
    @foreach (['from' => 'From', 'to' => 'To'] as $end => $endLabel)
        {{-- One id per input: a filter's id (->withAttribute('id', ...)) gets the end as a suffix. --}}
        @php($endAttributes = $attributes->has('id') ? $attributes->except('id')->merge(['id' => $attributes->get('id').'-'.$end]) : $attributes)
        <tk:input
            wire:model.live.debounce.300ms="{{ $model }}.{{ $end }}"
            loading
            loading:wire:target="{{ $model }}.{{ $end }},{{ $loadingTarget }}"
            :type="$filter->inputType()"
            :attributes="$endAttributes"
            :label="$end === 'from' ? $label : null"
            :aria-label="__($label).' '.__($endLabel)"
            :placeholder="__($endLabel)"
            :value="is_array($value) ? ($value[$end] ?? null) : null"
        />
    @endforeach
</div>
