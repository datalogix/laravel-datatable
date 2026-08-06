@php
    $headerSlot = $headerSlot ?? (isset($header) ? $header : null);
@endphp
@if ($headerSlot && $headerSlot->isNotEmpty())
    <div {{ $headerSlot->attributes }}>
        {{ $headerSlot }}
    </div>
@endif
