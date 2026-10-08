<?php

namespace Datalogix\DataTable\Filters;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithView;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\Label;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;

abstract class Filter
{
    use InteractsWithAttributes;
    use InteractsWithView;

    public function __construct(
        protected string $name,
        protected string $label,
        protected ?Closure $query = null,
        protected ?string $placeholder = null,
        protected mixed $defaultValue = null,
        protected ?LikeMode $likeMode = null,
        protected ?FullTextMode $fullTextMode = null,
    ) {}

    public static function make(
        string $name,
        ?string $label = null,
        ?string $placeholder = null
    ): static {
        $filter = new static(
            name: $name,
            label: $label ?? Label::fromName($name),
            placeholder: $placeholder,
        );

        return $filter->configure();
    }

    protected function configure(): static
    {
        return $this;
    }

    public function query(Closure $query): static
    {
        $this->query = $query;

        return $this;
    }

    public function defaultValue(mixed $defaultValue): static
    {
        $this->defaultValue = $defaultValue;

        return $this;
    }

    public function like(null|string|LikeMode $mode = LikeMode::Any): static
    {
        $this->likeMode = match (true) {
            $mode === null => null,
            // Like Column::searchable(): a typo is an error, not a silent exact match.
            is_string($mode) => LikeMode::tryFrom($mode) ?? throw new InvalidArgumentException("The like mode [{$mode}] is not a valid LikeMode value."),
            default => $mode,
        };

        $this->fullTextMode = null;

        return $this;
    }

    public function fullText(null|string|FullTextMode $mode = FullTextMode::Natural): static
    {
        $this->fullTextMode = match (true) {
            $mode === null => null,
            is_string($mode) => FullTextMode::tryFrom($mode) ?? throw new InvalidArgumentException("The full text mode [{$mode}] is not a valid FullTextMode value."),
            default => $mode,
        };

        $this->likeMode = null;

        return $this;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function placeholder(): ?string
    {
        return $this->placeholder;
    }

    /**
     * Livewire nests a dotted model path, so the filter of "author.name" arrives as ['author' => ['name' => ...]];
     * Arr::get() reads it either way, flat or nested.
     */
    public function value(DataTableState $state): mixed
    {
        return Arr::get($state->filters, $this->name()) ?? $this->defaultValue;
    }

    /**
     * Whether $state sets this filter to something else than its default. A filter the user emptied ('' or
     * [], never null, so that its default doesn't come back) is only a change when there is a default.
     */
    public function differsFromDefault(DataTableState $state): bool
    {
        $normalize = static fn (mixed $value): mixed => $value === '' || $value === [] ? null : $value;

        return $normalize($this->value($state)) != $normalize($this->defaultValue);
    }

    public function apply(Builder $query, DataTableState $state): void
    {
        $value = $this->acceptedValue($this->value($state));

        if ($value === null || $value === '' || $value === []) {
            return;
        }

        if ($this->query) {
            ($this->query)($query, $value, $this);

            return;
        }

        // An array only gets here through acceptedValue(), already down to its scalar items.
        if (! is_array($value) && ! is_scalar($value)) {
            return;
        }

        // A filter on "author.name" keeps the rows whose author matches.
        $relationPath = RelationPath::resolve($query->getModel(), $this->name());

        if ($relationPath) {
            $query->whereHas($relationPath->relation, fn (Builder $relationQuery) => $this->whereMatches($relationQuery, $relationPath->column, $value));

            return;
        }

        $this->whereMatches($query, $this->name(), $value);
    }

    /**
     * @param  string|int|float|bool|array<int, string|int|float|bool>  $value
     */
    protected function whereMatches(Builder $query, string $column, string|int|float|bool|array $value): void
    {
        if (is_array($value)) {
            $query->whereIn($column, $value);

            return;
        }

        if ($this->fullTextMode) {
            $query->whereFullText($column, (string) $value, $this->fullTextMode->options());

            return;
        }

        if ($this->likeMode) {
            $this->likeMode->apply($query, $column, (string) $value);

            return;
        }

        $query->where($column, $value);
    }

    /**
     * Filter values come from the client, which can send any shape. Without a query() callback of its own
     * to make sense of one, an array is refused: only a multi-value filter (SelectFilter) turns it into a
     * whereIn. A query() callback gets the value as it came, since it may expect an array (a date range...).
     */
    protected function acceptedValue(mixed $value): mixed
    {
        return is_array($value) && $this->query === null ? null : $value;
    }

    public function model(?string $builderName): string
    {
        return $builderName ? "dataTableStates.{$builderName}.filters.{$this->name()}" : "dataTableStates.filters.{$this->name()}";
    }

    public function render(DataTableState $state, ?string $builderName): View
    {
        $model = $this->model($builderName);

        return $this->makeView([
            'filter' => $this,
            'model' => $model,
            // A filter added next to existing ones is reported as an update to the whole filters bag.
            'loadingTarget' => $model.','.Str::beforeLast($model, '.'),
            'value' => $this->value($state),
            'label' => $this->label(),
            'placeholder' => $this->placeholder(),
            'attributes' => $this->attributesBag(),
        ]);
    }
}
