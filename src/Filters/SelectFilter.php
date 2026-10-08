<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use UnitEnum;

use function Illuminate\Support\enum_value;

class SelectFilter extends Filter
{
    protected array $options = [];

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
     * Takes what tallkit's select takes, read the way it reads them: value => label pairs, grouped ones, a
     * Collection, an enum class or its cases (each one's value, and label() when it has one), a model class or a
     * query (its records), or records (each one's id/value and name/label/title/text). Kept as the value => label
     * pairs the select sends, so the values it can send are the ones that get through. A model class or a query
     * is read once, when the table is built.
     *
     * @param  array<array-key, mixed>|Collection<array-key, mixed>|Builder|QueryBuilder|class-string<UnitEnum>|class-string<Model>  $options
     */
    public function options(array|Collection|Builder|QueryBuilder|string $options): static
    {
        if (is_string($options)) {
            $options = match (true) {
                is_subclass_of($options, UnitEnum::class) => $options::cases(),
                is_subclass_of($options, Model::class) => $options::query()->get(),
                default => [$options],
            };
        }

        if ($options instanceof Builder || $options instanceof QueryBuilder) {
            $options = $options->get();
        }

        $options = $options instanceof Collection ? $options->all() : $options;

        // A plain list sends its keys here (see selectOptions()), not its labels as tallkit's select would.
        $this->options = array_is_list($options) && array_filter($options, is_scalar(...)) === $options
            ? $options
            : $this->optionPairs($options);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>  $options
     * @return array<array-key, mixed>
     */
    protected function optionPairs(array $options): array
    {
        $pairs = [];

        foreach ($options as $key => $option) {
            if ($option instanceof UnitEnum) {
                $pairs[enum_value($option)] = method_exists($option, 'label') ? $option->label() : $option->name;

                continue;
            }

            $value = static::optionField($option, ['id', 'value']);
            $label = static::optionField($option, ['name', 'label', 'title', 'text']);

            if ($label === null && is_array($option)) {
                $pairs[$key] = $this->optionPairs($option);

                continue;
            }

            $pairs[$value ?? $key] = $label ?? ($option instanceof Model ? $option->getKey() : $option);
        }

        return $pairs;
    }

    protected static function optionField(mixed $option, array $fields): mixed
    {
        if (! is_array($option) && ! is_object($option)) {
            return null;
        }

        foreach ($fields as $field) {
            if (($found = data_get($option, $field)) !== null) {
                return $found;
            }
        }

        return null;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * The options as the select takes them, each sending its key. tallkit's select sends the label of a plain list
     * instead ([0 => 'No', 1 => 'Yes'] would send "No"), so a list goes to it as value/label pairs.
     */
    public function selectOptions(): array
    {
        $options = $this->getOptions();

        if (! array_is_list($options) || array_filter($options, is_scalar(...)) !== $options) {
            return $options;
        }

        return array_map(static fn (int $key, mixed $label): array => ['value' => $key, 'label' => $label], array_keys($options), $options);
    }

    /**
     * Only the declared options (their keys, grouped options included) get through, one or several:
     * a value the select never offered is dropped instead of reaching the query.
     */
    protected function acceptedValue(mixed $value): mixed
    {
        $allowed = $this->optionKeys($this->options);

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
        if (is_array($value) || $this->likeMode || $this->fullTextMode) {
            parent::whereMatches($query, $column, $value);

            return;
        }

        $query->where($column, $value);
    }

    /**
     * @return array<int, string>
     */
    protected function optionKeys(array $options): array
    {
        $keys = [];

        foreach ($options as $key => $label) {
            array_push($keys, ...(is_array($label) ? $this->optionKeys($label) : [(string) $key]));
        }

        return $keys;
    }
}
