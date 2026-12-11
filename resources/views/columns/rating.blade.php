@php $call = $column->isEditable($row) ? $column->getUpdateCall($row, '$event.target.value') : null; @endphp
@if ($call !== null)
    {{-- editable(): one radio per star, the one clicked sent as the new rating. --}}
    <tk:rating
        :value="(int) round($column->getRating($column->value($row)))"
        :max="$column->getMax()"
        :color="$column->getColor()"
        :size="$column->getSize()"
        :aria-label="__($column->getLabel())"
        :attributes="TALLKit::attributesMerge(['wire:change' => $call, 'aria-describedby' => $describedBy ?? null])"
    />
    {{-- Nothing for no value; 0 is one. tk:rating names the stars for screen readers ("4.5 of 5"). --}}
@elseif (! blank($value))
    <tk:rating
        :value="$column->getRating($value)"
        :max="$column->getMax()"
        :color="$column->getColor()"
        :size="$column->getSize()"
        readonly
    />
@endif
