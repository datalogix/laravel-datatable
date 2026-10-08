<span class="inline-flex items-center gap-0.5">
    @foreach ($column->stars($value) as $filled)
        <tk:icon
            :name="$filled ? 'star' : 'star-outline'"
            class="{{ $filled ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600' }}"
        />
    @endforeach
</span>
