<?php

namespace Datalogix\DataTable\Filters;

use Datalogix\DataTable\Concerns\InteractsWithOptions;
use Illuminate\Database\Eloquent\Builder;

class SelectFilter extends Filter
{
    use InteractsWithOptions;

    protected bool $multiple = false;

    /**
     * Lets the user pick several options: rows matching any of them are listed.
     */
    public function multiple(bool $multiple = true): static
    {
        $this->multiple = $multiple;

        return $this;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /**
     * Only the declared options (their keys, grouped options included) get through, one or several:
     * a value the select never offered is dropped instead of reaching the query.
     */
    protected function acceptedValue(mixed $value): mixed
    {
        $allowed = $this->optionKeys($this->getOptions());

        // Several values only where the select lets the user pick several.
        if (is_array($value) && ! $this->multiple) {
            return null;
        }

        if (is_array($value)) {
            return array_values(array_filter(
                $value,
                static fn (mixed $item): bool => is_scalar($item) && in_array((string) $item, $allowed, true),
            ));
        }

        return is_scalar($value) && in_array((string) $value, $allowed, true) ? $value : null;
    }

    /**
     * One option is matched the way several are (whereIn): as the column's own value, not as text. It is one the
     * table declared, so it suits the column.
     */
    protected function whereMatches(Builder $query, string $column, string|int|float|bool|array $value): void
    {
        if (is_array($value) || $this->likeMode instanceof LikeMode || $this->fullTextMode instanceof FullTextMode) {
            parent::whereMatches($query, $column, $value);

            return;
        }

        $query->where($column, $value);
    }
}
