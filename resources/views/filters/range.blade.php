{{-- tallkit's range: two inputs bound to "<filter>.from" and "<filter>.to", either end may be left empty. --}}
@php
    $ends = [];

    foreach (['from' => 'From', 'to' => 'To'] as $end => $endLabel) {
        $ends["{$end}:loading:wire:target"] = "{$model}.{$end},".($loadingTarget ?? $model);
        $ends["{$end}:aria-label"] = __(':label (:end)', ['label' => __($label), 'end' => __($endLabel)]);
        // One id per input: a filter's id (->withAttribute('id', ...)) gets the end as a suffix.
        $ends["{$end}:id"] = $attributes->has('id') ? $attributes->get('id').'-'.$end : null;
    }
@endphp
<tk:range
    wire:model.live.debounce.300ms="{{ $model }}"
    :type="$filter->getInputType()"
    loading
    :attributes="TALLKit::attributesMerge($attributes->except('id'), $ends)"
    :$label
/>
