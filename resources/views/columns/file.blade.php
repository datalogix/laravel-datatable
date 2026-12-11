@if ($files = $column->getFiles($value))
    <div class="flex flex-col gap-1">
        @foreach ($files as $file)
            @if (($url = $column->getUrl($file, $row)) !== null)
                <tk:link :href="$url" target="_blank" class="inline-flex items-center gap-2">
                    <tk:icon :name="$column->getIcon($file)" />

                    <span class="truncate">{{ $column->getFilename($file) }}</span>

                    @if ($column->hasSize() && ($size = $column->getFileSize($file)))
                        <span class="text-xs text-zinc-500 dark:text-zinc-400">({{ $size }})</span>
                    @endif
                </tk:link>
            @endif
        @endforeach
    </div>
@endif
