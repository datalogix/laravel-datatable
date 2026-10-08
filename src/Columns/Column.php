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
use Datalogix\DataTable\Support\CsvFormulaGuard;
use Datalogix\DataTable\Support\Label;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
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
        protected ?Closure $exporter = null,
        protected ?bool $draggable = null,
        protected ?bool $resizable = null,
        protected ?bool $pinnable = null,
        protected bool $sticky = false,
        protected bool $copyable = false,
    ) {}

    public static function make(string $name, ?string $label = null): static
    {
        $column = new static(
            name: $name,
            label: $label ?? Label::fromName($name),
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

        $this->searchMode = $searchable === false
            ? null
            : $this->resolveSearchMode($mode, default: LikeMode::Any);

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
            is_string($mode) => LikeMode::tryFrom($mode) ?? FullTextMode::tryFrom($mode) ?? throw new InvalidArgumentException(
                "The search mode [{$mode}] is not a valid LikeMode or FullTextMode value."
            ),
            // No `default` arm: $mode's declared type already covers every case above,
            // so PHP rejects anything else with a TypeError before the method runs.
            $mode instanceof LikeMode, $mode instanceof FullTextMode => $mode,
        };
    }

    public function formatUsing(Closure $formatter): static
    {
        $this->formatter = $formatter;

        return $this;
    }

    public function exportUsing(Closure $exporter): static
    {
        $this->exporter = $exporter;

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
            // Shift-click adds the column to the sorts instead of sorting by it alone.
            ? 'sortNamedDataTableBy('.Js::from($builder->key).', '.Js::from($this->sortColumn()).', $event.shiftKey)'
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

    public function hide(): static
    {
        $this->hidden = true;

        return $this;
    }

    public function show(): static
    {
        $this->hidden = false;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden === true;
    }

    /**
     * Whether this column can be reordered by dragging. Left unset, the table's own setting applies; set, it wins,
     * so a column can opt out of a table where dragging is on or opt in to one where it is off.
     */
    public function draggable(bool $draggable = true): static
    {
        $this->draggable = $draggable;

        return $this;
    }

    /**
     * Whether this column can be resized. Left unset, the table's own setting applies; set, it wins.
     */
    public function resizable(bool $resizable = true): static
    {
        $this->resizable = $resizable;

        return $this;
    }

    /**
     * Whether the user can pin this column (a button on its header keeps it in view, at the left edge, while the
     * table scrolls horizontally) and unpin it again. Left unset, the table's own setting applies; set, it wins.
     */
    public function pinnable(bool $pinnable = true): static
    {
        $this->pinnable = $pinnable;

        return $this;
    }

    /**
     * Starts this column pinned to the left edge: it stays in view while the table scrolls horizontally (the way
     * the actions column stays pinned to the right one). A pinned column is anchored: it can't be dragged, unless
     * the user can unpin it (see pinnable()).
     */
    public function sticky(bool $sticky = true): static
    {
        $this->sticky = $sticky;

        return $this;
    }

    /**
     * @param  bool  $default  Whether the table lets its columns be dragged, for a column that doesn't say.
     * @param  bool  $pinnable  Whether the user can unpin the column: a sticky column that can be unpinned can be dragged once it is.
     */
    public function isDraggable(bool $default = true, bool $pinnable = false): bool
    {
        return ($pinnable || ! $this->sticky) && ($this->draggable ?? $default);
    }

    /**
     * @param  bool  $default  Whether the table lets its columns be resized, for a column that doesn't say.
     */
    public function isResizable(bool $default = true): bool
    {
        return $this->resizable ?? $default;
    }

    /**
     * @param  bool  $default  Whether the table lets its columns be pinned, for a column that doesn't say.
     */
    public function isPinnable(bool $default = true): bool
    {
        return $this->pinnable ?? $default;
    }

    public function isSticky(): bool
    {
        return $this->sticky;
    }

    /**
     * Adds a copy-to-clipboard button next to the rendered value, copying the column's plain
     * export value (see exportValue()) rather than whatever markup the value renders as.
     */
    public function copyable(bool $copyable = true): static
    {
        $this->copyable = $copyable;

        return $this;
    }

    public function isCopyable(): bool
    {
        return $this->copyable;
    }

    public function build(mixed $row): string
    {
        $value = $this->value($row);

        if ($this->formatter) {
            $value = ($this->formatter)($value, $row, $this);
        }

        $html = match (true) {
            $this->view !== null => $this->makeView([
                'value' => $value,
                'row' => $row,
                'column' => $this,
            ])->render(),
            $value instanceof Htmlable => $value->toHtml(),
            default => $this->render($value),
        };

        if (! $this->copyable) {
            return $html;
        }

        $content = $this->exportValue($row);

        if (blank($content)) {
            return $html;
        }

        return view('datatable::columns.copyable', [
            'html' => $html,
            'content' => $content,
        ])->render();
    }

    protected function render(mixed $value): string
    {
        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        return e($value);
    }

    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = $this->value($row);

        if ($this->exporter) {
            $value = ($this->exporter)($value, $row, $this);
        }

        if (is_array($value)) {
            $value = implode(', ', $value);
        }

        if ($value instanceof Carbon || $value instanceof DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }

        if (is_string($value)) {
            $value = $this->sanitizeForExport($value);
        }

        return $value;
    }

    protected function sanitizeForExport(string $value): string
    {
        return CsvFormulaGuard::sanitize($value);
    }
}
