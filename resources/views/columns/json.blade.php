@if (($data = $column->getData($value)) !== null)
    <tk:pretty-print-json :$data />
@endif
