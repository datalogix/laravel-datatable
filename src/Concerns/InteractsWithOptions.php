<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use UnitEnum;

use function Illuminate\Support\enum_value;

/**
 * The options of a select (SelectFilter, SelectColumn): what tallkit's select takes, and the keys allowed back.
 */
trait InteractsWithOptions
{
    protected array $options = [];

    /** @var (Closure(): Collection<array-key, mixed>)|null The query options() was given, until first read. */
    protected ?Closure $optionsResolver = null;

    protected bool $searchableOptions = false;

    /**
     * Takes what tallkit's select takes, read the way it reads them: value => label pairs, grouped ones, a
     * Collection, an enum class or its cases (each one's value, and label() when it has one), a model class or a
     * query (its records), or records (each one's id/value and name/label/title/text). Kept as the value => label
     * pairs the select sends, so the values it can send are the ones that get through. A model class or a query
     * is read the first time the options are, once per table build: a request that neither shows the filter nor
     * filters by it doesn't run it.
     *
     * @param  array<array-key, mixed>|Collection<array-key, mixed>|Builder|QueryBuilder|class-string<UnitEnum>|class-string<Model>  $options
     */
    public function options(array|Collection|Builder|QueryBuilder|string $options): static
    {
        $this->optionsResolver = null;

        if (is_string($options) && is_subclass_of($options, Model::class)) {
            $options = $options::query();
        }

        if ($options instanceof Builder || $options instanceof QueryBuilder) {
            $query = clone $options;
            $this->options = [];
            $this->optionsResolver = static fn (): Collection => $query->get();

            return $this;
        }

        $this->options = $this->normalizeOptions($options);

        return $this;
    }

    /**
     * @param  array<array-key, mixed>|Collection<array-key, mixed>|string  $options
     * @return array<array-key, mixed>
     */
    protected function normalizeOptions(array|Collection|string $options): array
    {
        if (is_string($options)) {
            $options = is_subclass_of($options, UnitEnum::class) ? $options::cases() : [$options];
        }

        $options = $options instanceof Collection ? $options->all() : $options;

        // A plain list sends its keys here (see selectOptions()), not its labels as tallkit's select would.
        return array_is_list($options) && array_filter($options, is_scalar(...)) === $options
            ? $options
            : $this->optionPairs($options);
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
        if ($this->optionsResolver instanceof Closure) {
            $this->options = $this->normalizeOptions(($this->optionsResolver)());
            $this->optionsResolver = null;
        }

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
     * Whether $value is the key of one of the options (grouped ones included), as the select sends it.
     */
    public function isOption(mixed $value): bool
    {
        return is_scalar($value) && in_array((string) $value, $this->optionKeys($this->getOptions()), true);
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

    /**
     * A combobox with a search box (tallkit's tk:combobox) instead of a plain select, for long lists of options.
     * Not a column's searchable(), which puts it in the table's search.
     */
    public function searchableOptions(bool $searchable = true): static
    {
        $this->searchableOptions = $searchable;

        return $this;
    }

    public function hasSearchableOptions(): bool
    {
        return $this->searchableOptions;
    }
}
