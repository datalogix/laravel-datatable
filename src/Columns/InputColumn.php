<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\NumberRangeFilter;

/**
 * A text field (tallkit's tk:input) that saves its text, or with numeric() its number, when the user leaves it or
 * presses Enter.
 */
class InputColumn extends EditableColumn
{
    protected bool $numeric = false;

    protected ?string $placeholder = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    protected function defaultFilter(string $name): ?Filter
    {
        return $this->numeric ? NumberRangeFilter::make(name: $name) : parent::defaultFilter($name);
    }

    protected function defaultAlign(): ?string
    {
        return $this->numeric ? 'right' : null;
    }

    /**
     * A number field, which saves only a number: an emptied field is refused, as it isn't one.
     */
    public function numeric(bool $numeric = true): static
    {
        $this->numeric = $numeric;

        return $this;
    }

    public function isNumeric(): bool
    {
        return $this->numeric;
    }

    public function placeholder(?string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function getPlaceholder(): ?string
    {
        return $this->placeholder;
    }

    /**
     * A numeric() field's rules() compare its number (max:1000 is a thousand), not its length.
     */
    protected function baseRules(): array
    {
        return $this->numeric ? ['numeric'] : [];
    }

    /**
     * A number for a numeric() column; otherwise text, trimmed (an emptied field saves "": refuse it with rules()).
     */
    public function acceptedValue(mixed $value): mixed
    {
        if ($this->numeric) {
            return is_numeric($value) ? $value + 0 : null;
        }

        return is_string($value) || is_int($value) || is_float($value) ? trim((string) $value) : null;
    }
}
