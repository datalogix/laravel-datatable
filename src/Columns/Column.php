<?php

namespace Datalogix\DataTable\Columns;

use Closure;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithView;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\SelectFilter;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use InvalidArgumentException;

abstract class Column
{
    use InteractsWithAttributes;
    use InteractsWithView;

    protected function __construct(
        protected string $name,
        protected string $label,
        protected ?string $sortColumn = null,
        protected ?string $searchColumn = null,
        protected LikeMode|FullTextMode|null $searchMode = null,
        protected ?Filter $filter = null,
        protected ?bool $hidden = null,
        protected ?Closure $formatter = null,
    ) {}

    public static function make(string $name, ?string $label = null): static
    {
        $column = new static(
            name: $name,
            label: $label ?? Str::headline(str_replace('.', ' ', $name)),
        );

        return $column->configure();
    }

    protected function configure(): static
    {
        return $this;
    }

    public function sortable(bool|string $sortable = true): static
    {
        $this->sortColumn = match (true) {
            $sortable === false => null,
            is_string($sortable) => $sortable,
            default => $this->name(),
        };

        return $this;
    }

    public function searchable(bool|string $searchable = true, null|bool|string|LikeMode|FullTextMode $mode = null): static
    {
        $this->searchColumn = match (true) {
            $searchable === false => null,
            is_string($searchable) => $searchable,
            default => $this->name(),
        };

        $this->searchMode = $this->resolveSearchMode($mode, default: LikeMode::Any);

        return $this;
    }

    public function filterable(
        bool|string|array $filterable = true,
        null|bool|string|LikeMode|FullTextMode $mode = null,
        ?array $options = null,
    ): static {
        if ($filterable === false) {
            $this->filter = null;

            return $this;
        }

        $name = is_string($filterable) ? $filterable : $this->name();
        $options ??= is_array($filterable) ? $filterable : null;

        $searchMode = $this->resolveSearchMode($mode, default: $options === null ? LikeMode::Any : null);

        $this->filter = match (true) {
            $options !== null => SelectFilter::make(name: $name)
                ->options(options: $options),
            default => InputFilter::make(name: $name),
        };

        match (true) {
            $searchMode instanceof FullTextMode => $this->filter->fullText($searchMode),
            $searchMode instanceof LikeMode => $this->filter->like($searchMode),
            default => null,
        };

        return $this;
    }

    protected function resolveSearchMode(null|bool|string|LikeMode|FullTextMode $mode, LikeMode|FullTextMode|null $default): LikeMode|FullTextMode|null
    {
        return match (true) {
            $mode === null, $mode === true => $default,
            $mode === false => null,
            is_string($mode) => LikeMode::tryFrom($mode) ?? FullTextMode::tryFrom($mode),
            $mode instanceof LikeMode, $mode instanceof FullTextMode => $mode,
            default => throw new InvalidArgumentException('The search mode must be false, null, a LikeMode/FullTextMode case, or a valid LikeMode/FullTextMode value.'),
        };
    }

    public function formatUsing(Closure $formatter): static
    {
        $this->formatter = $formatter;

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

    public function sortColumn(): ?string
    {
        return $this->sortColumn;
    }

    public function sortAction(DataTableBuilder $builder): ?string
    {
        return $this->isSortable()
            ? 'sortNamedDataTableBy('.Js::from($builder->key).', '.Js::from($this->sortColumn()).')'
            : null;
    }

    public function searchColumn(): ?string
    {
        return $this->searchColumn;
    }

    public function searchMode(): LikeMode|FullTextMode|null
    {
        return $this->searchMode;
    }

    public function filter(): ?Filter
    {
        return $this->filter;
    }

    public function isSortable(): bool
    {
        return $this->sortColumn() !== null;
    }

    public function isSearchable(): bool
    {
        return $this->searchColumn() !== null;
    }

    public function isFilterable(): bool
    {
        return $this->filter() !== null;
    }

    public function value(mixed $row): mixed
    {
        return data_get($row, $this->name());
    }

    public function hide()
    {
        $this->hidden = true;

        return $this;
    }

    public function show()
    {
        $this->hidden = false;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden === true;
    }

    public function build(mixed $row): string
    {
        $value = $this->value($row);

        if ($this->formatter) {
            $value = ($this->formatter)($value, $row, $this);
        }

        if ($this->view !== null) {
            return $this->makeView([
                'value' => $value,
                'row' => $row,
                'column' => $this,
            ])->render();
        }

        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return $this->render($value);
    }

    protected function render(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        return e($value);
    }
}
