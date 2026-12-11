{{-- Nothing for no value; 0 is one. "accent" is tallkit's variant rather than a color. --}}
@if (! blank($value))
    <tk:progress
        :value="$column->getPercent($value)"
        :color="$column->getColor() === 'accent' ? null : $column->getColor()"
        :variant="$column->getColor() === 'accent' ? 'accent' : null"
        :thresholds="$column->getThresholds()"
        :label="$column->getLabel()"
        size="sm"
        class="w-full min-w-24"
    />
@endif
