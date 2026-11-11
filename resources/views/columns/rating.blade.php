{{-- Nothing for no value; 0 is one. --}}
@if (! blank($value))
    @php $stars = $column->stars($value); @endphp
    <span
        role="img"
        aria-label="{{ __(':value of :max', ['value' => count(array_filter($stars)), 'max' => $column->getMax()]) }}"
        class="inline-flex items-center gap-0.5"
    >
        @foreach ($stars as $filled)
            <tk:icon
                :name="$filled ? 'star' : 'star-outline'"
                class="{{ $filled ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600' }}"
            />
        @endforeach
    </span>
@endif
