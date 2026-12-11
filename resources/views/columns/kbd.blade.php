@php $text = $column->displayValue($value); @endphp
@if (! blank($text) && $column->isShortcut())
    <tk:kbd :shortcut="(string) $text" :size="$column->getSize()" />
@elseif (! blank($text))
    {{-- As slot text: a label would go through __(), translating the row's data. --}}
    <tk:kbd :size="$column->getSize()">{{ $text }}</tk:kbd>
@endif
