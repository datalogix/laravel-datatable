{{-- Nothing for no value; 0 is one. --}}
@if (! blank($value))
    <tk:progress :value="$column->percent($value)" :variant="$column->getVariant()" size="sm" />
@endif
