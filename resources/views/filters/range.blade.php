{{-- Two inputs bound to "<filter>.from" and "<filter>.to": either end may be left empty. --}}
<fieldset class="min-w-0">
    {{-- Styled as the other filters' labels, and hidden with them where those are (the filter row under the headers). --}}
    <tk:label as="legend" :$label container:class="mb-2" />

    <div class="flex items-end gap-2">
        @foreach (['from' => 'From', 'to' => 'To'] as $end => $endLabel)
            {{-- One id per input: a filter's id (->withAttribute('id', ...)) gets the end as a suffix. --}}
            @php($endAttributes = $attributes->has('id') ? $attributes->except('id')->merge(['id' => $attributes->get('id').'-'.$end]) : $attributes)
            <tk:input
                wire:model.live.debounce.300ms="{{ $model }}.{{ $end }}"
                loading
                loading:wire:target="{{ $model }}.{{ $end }},{{ $loadingTarget ?? $model }}"
                :type="$filter->inputType()"
                :attributes="$endAttributes"
                :label="$endLabel"
                :aria-label="__(':label (:end)', ['label' => __($label), 'end' => __($endLabel)])"
                :value="is_array($value) ? ($value[$end] ?? null) : null"
            />
        @endforeach
    </div>
</fieldset>
