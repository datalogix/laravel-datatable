@php
    $items = $column->visibleItems($value);
    $remaining = $column->remainingCount($value);
@endphp
@if ($items->isNotEmpty() || $remaining > 0)
    <span class="inline-flex flex-wrap items-center gap-1">
        @foreach ($items as $item)
            {{-- Slot text, like the badge column: the data isn't translated. --}}
            <tk:badge>{{ $item }}</tk:badge>
        @endforeach

        @if ($remaining > 0)
            <tk:badge :label="'+'.$remaining" />
        @endif
    </span>
@endif
