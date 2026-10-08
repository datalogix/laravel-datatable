@if (! blank($value))
    <span class="inline-flex items-center gap-2">
        @if ($color = $column->cssColor($value))
            <span
                class="h-4 w-4 shrink-0 rounded-full border border-black/10 dark:border-white/10"
                style="background-color: {{ $color }}"
            ></span>
        @endif

        @if ($column->hasText())
            <span>{{ $value }}</span>
        @endif
    </span>
@endif
