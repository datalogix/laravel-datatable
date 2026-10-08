@php

$headerSlot = $headerSlot ?? (isset($header) ? $header : null);
$hasHeader = $headerSlot && $headerSlot->isNotEmpty();

@endphp
@if ($hasHeader)
    <div {{ $headerSlot->attributes }}>
        {{ $headerSlot }}
    </div>
@endif
