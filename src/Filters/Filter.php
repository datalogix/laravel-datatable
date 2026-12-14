<?php

namespace Datalogix\DataTable\Filters;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithView;
use Datalogix\DataTable\DataTableState;
use Datalogix\DataTable\Support\ExactMatch;
use Datalogix\DataTable\Support\Label;
use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @phpstan-consistent-constructor
 */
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
        protected ?string $column = null,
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

        if (($view = $filter->defaultView()) !== null) {
            $filter->view($view);
        }

        return $filter->configure();
    }

    /**
     * The view the filter renders with; null for the one named after its class. Set before configure(), so a
     * subclass overriding configure() keeps it without calling parent::configure().
     */
    protected function defaultView(): ?string
    {
        return null;
    }

    protected function configure(): static
    {
        return $this;
    }

    public function queryUsing(Closure $query): static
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

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * The column the filter matches, when it isn't the one it is named after: the name still keys its value.
     */
    public function column(?string $column): static
    {
        $this->column = $column;

        return $this;
    }

    public function getColumn(): string
    {
        return $this->column ?? $this->getName();
    }

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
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
     * Livewire nests a dotted model path, so the filter of "author.name" arrives as ['author' => ['name' => ...]];
     * Arr::get() reads it either way, flat or nested.
     */
    public function value(DataTableState $state): mixed
    {
        return Arr::get($state->filters, $this->getName()) ?? $this->defaultValue;
    }

    /**
     * Whether $state sets this filter to something else than its default. A filter the user emptied ('' or
     * [], never null, so that its default doesn't come back) is only a change when there is a default.
     */
    public function differsFromDefault(DataTableState $state): bool
    {
        $value = $this->emptyToNull($this->typedValue($this->value($state)));
        $default = $this->emptyToNull($this->defaultValue);

        // Emptied against a default of false or 0 is a change: loosely, null would equal them. Otherwise loosely,
        // since the browser sends "1" for a default of true or 1.
        return ($value === null) !== ($default === null) || $value != $default;
    }

    /**
     * Whether the filter narrows the table in $state, by its default value included.
     */
    public function isActive(DataTableState $state): bool
    {
        return $this->emptyToNull($this->acceptedValue($this->typedValue($this->value($state)))) !== null;
    }

    /**
     * An array whose every item is empty (a range with neither end set) is as empty as [].
     */
    protected function emptyToNull(mixed $value): mixed
    {
        return $value === '' || $value === []
            || (is_array($value) && array_filter($value, static fn (mixed $item): bool => ! in_array($item, [null, '', []], true)) === [])
            ? null
            : $value;
    }

    public function apply(Builder $query, DataTableState $state): void
    {
        $value = $this->acceptedValue($this->typedValue($this->value($state)));

        if (in_array($value, [null, '', []], true)) {
            return;
        }

        if ($this->query instanceof Closure) {
            ($this->query)($query, $value, $this);

            return;
        }

        // An array only gets here through acceptedValue(), already down to its scalar items.
        if (! is_array($value) && ! is_scalar($value)) {
            return;
        }

        // A filter on "author.name" keeps the rows whose author matches.
        $relationPath = RelationPath::resolve($query->getModel(), $this->getColumn());

        if ($relationPath instanceof RelationPath) {
            $query->whereHas($relationPath->relation, fn (Builder $relationQuery) => $this->whereMatches($relationQuery, $relationPath->column, $value));

            return;
        }

        $this->whereMatches($query, $this->getColumn(), $value);
    }

    /**
     * Typed text, as the search is: without the spaces around it and cut to `max_search_length`, so "  " is
     * no filter and a pasted novel no unbounded LIKE.
     */
    protected function typedValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $maxLength = config('datatable.max_search_length', 255);
        $value = trim($value);

        return $maxLength === null ? $value : mb_substr($value, 0, max(1, (int) $maxLength));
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

        if ($this->fullTextMode instanceof FullTextMode) {
            $query->whereFullText($column, (string) $value, $this->fullTextMode->options());

            return;
        }

        if ($this->likeMode instanceof LikeMode) {
            $this->likeMode->apply($query, $column, (string) $value);

            return;
        }

        ExactMatch::apply($query, $column, $value);
    }

    /**
     * Filter values come from the client, which can send any shape. Without a query() callback of its own
     * to make sense of one, an array is refused: only a multi-value filter (SelectFilter) turns it into a
     * whereIn. A query() callback gets the value as it came, since it may expect an array (a date range...).
     */
    protected function acceptedValue(mixed $value): mixed
    {
        return is_array($value) && ! $this->query instanceof Closure ? null : $value;
    }

    public function getWireModel(?string $builderName): string
    {
        return $builderName ? "dataTableStates.{$builderName}.filters.{$this->getName()}" : "dataTableStates.filters.{$this->getName()}";
    }

    public function render(DataTableState $state, ?string $builderName): View
    {
        $model = $this->getWireModel($builderName);

        return $this->makeView([
            'filter' => $this,
            'model' => $model,
            // A filter added next to existing ones is reported as an update to the whole filters bag.
            'loadingTarget' => $model.','.Str::beforeLast($model, '.'),
            'value' => $this->value($state),
            'label' => $this->getLabel(),
            'placeholder' => $this->getPlaceholder(),
            'attributes' => $this->getAttributesBag(),
        ]);
    }
}
