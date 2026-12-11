@if ($country = $column->getCountry($value))
    @php $name = $column->getCountryName($country); @endphp
    <span class="inline-flex items-center gap-2">
        {{-- Named by the text next to it, or by its own alt when it stands alone. --}}
        <tk:flag
            :country="$country"
            :circle="$column->isCircle()"
            :size="$column->getSize()"
            :alt="$column->hasText() ? null : $name"
            :tooltip="$column->hasText() ? null : $name"
        />
        @if ($column->hasText())
            <span>{{ $name }}</span>
        @endif
    </span>
@endif
