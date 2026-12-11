{{-- Cut to maxLines() by the column, the whole code in the cell's tooltip (getTooltip()). --}}
@php $code = $column->getShownCode($value); @endphp
@if ($code !== '')
    <tk:code :code="$code" :language="$column->getLanguage()" :highlight="$column->isHighlighted()" />
@endif
