@if (! blank($value))
    @php $color = $column->getCssColor($value); @endphp
    <span class="inline-flex items-center gap-2">
        @if ($color !== null)
            <span
                class="h-4 w-4 shrink-0 rounded-full border border-black/10 dark:border-white/10"
                style="background-color: {{ $color }}"
                @unless ($column->hasText())
                    role="img"
                    aria-label="{{ $color }}"
                @endunless
            ></span>
        @endif

        {{-- Without a swatch, the text is all there is to show. --}}
        @if ($column->hasText() || $color === null)
            <span>{{ $column->displayValue($value) }}</span>
        @endif
    </span>
@endif
