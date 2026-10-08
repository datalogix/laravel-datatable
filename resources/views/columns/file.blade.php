@if ($files = $column->files($value))
    <div class="flex flex-col gap-1">
        @foreach ($files as $file)
            @if (($url = $column->resolveUrl($file, $row)) !== null)
                <tk:link
                    :href="$url"
                    target="_blank"
                    class="inline-flex items-center gap-2"
                >
                    <tk:icon :name="$column->resolveIcon($file)" />

                    <span class="truncate">{{ $column->filename($file) }}</span>

                    @if ($column->showsSize() && ($size = $column->fileSize($file)))
                        <span class="text-xs text-zinc-400">({{ $size }})</span>
                    @endif
                </tk:link>
            @endif
        @endforeach
    </div>
@endif
