@php

$items = $column->visibleItems($value);
$remaining = $column->remaining($value);

@endphp
@if ($items->isNotEmpty() || $remaining > 0)
    <span class="inline-flex flex-wrap items-center gap-1">
        @foreach ($items as $item)
            <tk:badge :label="$item" />
        @endforeach

        @if ($remaining > 0)
            <tk:badge :label="'+' . $remaining" />
        @endif
    </span>
@endif
