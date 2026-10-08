@if (($url = $column->url($value)) !== null)
    <tk:link
        :href="$url"
        target="_blank"
        class="inline-flex items-center gap-2"
    >
        <tk:icon :name="$column->icon($value)" />

        <span class="truncate">{{ $column->filename($value) }}</span>

        @if ($size = $column->size($value))
            <span class="text-xs text-zinc-400">({{ $size }})</span>
        @endif
    </tk:link>
@endif
