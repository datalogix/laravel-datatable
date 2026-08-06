<?php

namespace Datalogix\DataTable\Filters;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithView;
use Datalogix\DataTable\DataTableState;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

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
            label: $label ?? Str::headline(str_replace('_', ' ', $name)),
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
            is_string($mode) => LikeMode::tryFrom($mode),
            default => $mode,
        };

        $this->fullTextMode = null;

        return $this;
    }

    public function fullText(null|string|FullTextMode $mode = FullTextMode::Natural): static
    {
        $this->fullTextMode = match (true) {
            $mode === null => null,
            is_string($mode) => FullTextMode::tryFrom($mode),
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

    public function value(DataTableState $state): mixed
    {
        return $state->filters[$this->name()] ?? $this->defaultValue;
    }

    public function apply(Builder $query, DataTableState $state): void
    {
        $value = $this->value($state);

        if ($value === null || $value === '') {
            return;
        }

        if ($this->query) {
            ($this->query)($query, $value, $this);

            return;
        }

        if (! is_scalar($value)) {
            return;
        }

        if ($this->fullTextMode) {
            $query->whereFullText($this->name(), (string) $value, $this->fullTextMode->options());

            return;
        }

        if ($this->likeMode) {
            if (LikeMode::whereLikeMacroAvailable()) {
                [$start, $end] = $this->likeMode->wildcards();

                $query->whereLike($this->name(), LikeMode::escape((string) $value), $start, $end);
            } else {
                $query->where($this->name(), 'like', $this->likeMode->pattern((string) $value));
            }

            return;
        }

        $query->where($this->name(), $value);
    }

    public function render(DataTableState $state, ?string $builderName): View
    {
        return $this->makeView([
            'filter' => $this,
            'model' => $builderName ? "dataTableStates.{$builderName}.filters.{$this->name()}" : "dataTableStates.filters.{$this->name()}",
            'value' => $this->value($state),
            'label' => $this->label(),
            'placeholder' => $this->placeholder(),
            'attributes' => $this->attributesBag(),
        ]);
    }
}
