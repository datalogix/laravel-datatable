<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\Filter;

/**
 * A switch (tallkit's tk:switch) that turns a boolean attribute on and off from the table.
 */
class ToggleColumn extends EditableColumn
{
    protected function defaultFilter(string $name): ?Filter
    {
        return BooleanFilter::make(name: $name);
    }

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function acceptedValue(mixed $value): mixed
    {
        return is_bool($value) ? $value : null;
    }
}
