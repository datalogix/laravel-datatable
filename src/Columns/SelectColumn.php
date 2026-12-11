<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Concerns\InteractsWithOptions;
use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\SelectFilter;

use function Illuminate\Support\enum_value;

/**
 * A select (tallkit's tk:select) that changes an attribute from the table, to one of its options() only.
 */
class SelectColumn extends EditableColumn
{
    use InteractsWithOptions;

    protected function defaultFilter(string $name): ?Filter
    {
        return SelectFilter::make(name: $name)->options($this->getOptions());
    }

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * The option key the row's value is, as the select marks it selected.
     */
    public function getSelected(mixed $value): ?string
    {
        $value = enum_value($value);

        return is_scalar($value) ? (string) $value : null;
    }

    public function acceptedValue(mixed $value): mixed
    {
        return $this->isOption($value) ? $value : null;
    }
}
