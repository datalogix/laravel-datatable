<?php

namespace Datalogix\DataTable\Columns;

use BackedEnum;
use Closure;
use Datalogix\DataTable\Concerns\Configurable;
use Datalogix\DataTable\Concerns\InteractsWithAttributes;
use Datalogix\DataTable\Concerns\InteractsWithView;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\Filter;
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Support\Label;
use DateTimeInterface;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;
use Illuminate\Support\Collection;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\View\ComponentAttributeBag;
use InvalidArgumentException;
use LogicException;
use Stringable;
use TALLKit\TALLKit;
use UnitEnum;

use function Illuminate\Support\enum_value;

/**
 * @phpstan-consistent-constructor
 */
abstract class Column
{
    use Configurable;
    use InteractsWithAttributes;
    use InteractsWithView;

    /**
     * The aggregates a summary can show under a column.
     */
    public const SUMMARIES = ['sum', 'avg', 'min', 'max', 'count'];

    /**
     * A muted, smaller line under the cell's value: a text, or a closure getting the value and the row.
     */
    protected string|Closure|null $description = null;

    /**
     * What a cell shows, muted, for a null or blank value.
     */
    protected string|Closure|null $placeholder = null;

    protected function __construct(
        protected string $name,
        protected string $label,
        protected ?string $sortColumn = null,
        protected ?string $searchColumn = null,
        protected LikeMode|FullTextMode|null $searchMode = null,
        protected ?Filter $filter = null,
        protected bool|Closure|null $hidden = null,
        protected ?Closure $formatter = null,
        protected ?Closure $exporter = null,
        protected ?bool $draggable = null,
        protected ?bool $resizable = null,
        protected ?bool $pinnable = null,
        protected bool $sticky = false,
        protected bool $copyable = false,
        protected ?string $headerTooltip = null,
        protected ?int $truncate = null,
        protected ?bool $wrap = null,
        protected array $summaries = [],
        protected ?string $align = null,
        protected string|Closure|null $tooltip = null,
        protected bool $toggleable = true,
    ) {}

    public static function make(string $name, ?string $label = null): static
    {
        $column = new static(
            name: $name,
            label: $label ?? Label::fromName($name),
        );

        if (($view = $column->defaultView()) !== null) {
            $column->view($view);
        }

        return $column->configure()->applyConfigurations();
    }

    /**
     * The view the column's cells render with; null renders the value as escaped text. Set before configure(),
     * so a subclass overriding configure() keeps it without calling parent::configure().
     */
    protected function defaultView(): ?string
    {
        return null;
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
            default => $this->getQueryColumn(),
        };

        return $this;
    }

    public function searchable(bool|string $searchable = true, null|bool|string|LikeMode|FullTextMode $mode = null): static
    {
        $this->searchColumn = match (true) {
            $searchable === false => null,
            is_string($searchable) => $searchable,
            default => $this->getQueryColumn(),
        };

        $this->searchMode = $searchable === false
            ? null
            : $this->resolveSearchMode($mode, default: LikeMode::Any);

        return $this;
    }

    public function filterable(
        bool|string|array|Collection $filterable = true,
        null|bool|string|LikeMode|FullTextMode $mode = null,
        array|Collection|string|null $options = null,
    ): static {
        if ($filterable === false) {
            $this->filter = null;

            return $this;
        }

        // An enum class given first is the options, like an array of them: filterable(Status::class).
        if (is_string($filterable) && enum_exists($filterable)) {
            [$options, $filterable] = [$options ?? $filterable, true];
        }

        $name = is_string($filterable) ? $filterable : $this->getName();
        $options ??= is_array($filterable) || $filterable instanceof Collection ? $filterable : null;

        $searchMode = $this->resolveSearchMode($mode, default: $options === null ? LikeMode::Any : null);

        // Without options or a mode, the filter that suits the column (yes/no, a range of dates...).
        $filter = $options === null && $mode === null ? $this->defaultFilter($name) : null;

        if (! $filter instanceof Filter) {
            $filter = $options !== null
                ? SelectFilter::make(name: $name)->options(options: $options)
                : InputFilter::make(name: $name);

            // null (mode: false, or a select's options) is an exact match, which an InputFilter has to be told.
            match (true) {
                $searchMode instanceof FullTextMode => $filter->fullText($searchMode),
                default => $filter->like($searchMode),
            };
        }

        // Named after the column, it matches what the column reads ("tags.name" for a RelationColumn on tags).
        if (! is_string($filterable)) {
            $filter->column($this->getQueryColumn());
        }

        $this->filter = $filter;

        return $this;
    }

    /**
     * The filter filterable() gives this column when told nothing else; null for a text input.
     */
    protected function defaultFilter(string $name): ?Filter
    {
        return null;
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

    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Called with the table's model once both the column and the model are known, for a column whose
     * queries depend on it (a UserColumn on a relation sorts and searches by the related user's name).
     */
    public function usingModel(Model $model): static
    {
        return $this;
    }

    /**
     * Called with the table the column is added to, for a column whose cells call back into it (EditableColumn).
     *
     * @internal Used by DataTableBuilder.
     */
    public function usingTable(DataTableBuilder $table): static
    {
        return $this;
    }

    /**
     * The column sortable(), searchable() and filterable() use when told none.
     */
    public function getQueryColumn(): string
    {
        return $this->getName();
    }

    /**
     * Moves sortable(), searchable() and filterable() that went by $previous, the query column before it changed,
     * to the current one; any other column they were given is kept.
     */
    protected function moveQueriesFrom(string $previous): void
    {
        $current = $this->getQueryColumn();

        if ($this->sortColumn === $previous) {
            $this->sortColumn = $current;
        }

        if ($this->searchColumn === $previous) {
            $this->searchColumn = $current;
        }

        if ($this->filter?->getColumn() === $previous) {
            $this->filter->column($current);
        }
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

    /**
     * Shows aggregates of the column under the table ("sum", "avg", "min", "max", "count"), over every row the
     * table lists with its search and filters, not only the page on screen. The column has to be one of the
     * table's own (not "author.name").
     */
    public function summarize(string ...$functions): static
    {
        foreach ($functions as $function) {
            if (! in_array($function, $this->allowedSummaries(), true)) {
                throw new InvalidArgumentException("The summary [{$function}] must be one of: ".implode(', ', $this->allowedSummaries()).'.');
            }
        }

        $this->summaries = array_values(array_unique($functions));

        return $this;
    }

    /**
     * @return array<int, string>
     */
    protected function allowedSummaries(): array
    {
        return static::SUMMARIES;
    }

    /**
     * @return array<int, string>
     */
    public function getSummaries(): array
    {
        return $this->summaries;
    }

    /**
     * An aggregate as it shows under the column: formatted like the column's own values (a NumberColumn's
     * locale, decimals, currency...), a count as a plain number. $row is a model of the table, for what a
     * column reads from it (a DateColumn, the attribute's cast).
     */
    public function formatSummary(string $function, mixed $value, mixed $row = null): string
    {
        if ($value === null) {
            return '';
        }

        return match (true) {
            $function === 'count' => e(app(TALLKit::class)->formatNumber((int) $value)),
            in_array($function, ['sum', 'avg'], true) => $this->renderSummary($value),
            default => $this->render($value),
        };
    }

    /**
     * A sum or an average, which a column showing something else than numbers (a boolean's average, a rating's)
     * can't render as one of its values: a number with up to 2 decimals, in the app's locale.
     */
    protected function renderSummary(mixed $value): string
    {
        return is_numeric($value) ? e(app(TALLKit::class)->formatNumber((float) $value, 2)) : $this->render($value);
    }

    /**
     * What a summary aggregates, given the column as SQL: the column itself, unless its values need reading
     * first (a boolean, as 0 or 1).
     */
    public function summaryExpression(string $column, Grammar $grammar): string
    {
        return $column;
    }

    /**
     * A word on what the column holds, shown as a tooltip on its header.
     */
    public function headerTooltip(?string $tooltip): static
    {
        $this->headerTooltip = $tooltip;

        return $this;
    }

    public function getHeaderTooltip(): ?string
    {
        return $this->headerTooltip;
    }

    /**
     * Cuts a cell's text to $characters (with "..."), the whole text in a tooltip. Null shows it all.
     */
    public function truncate(?int $characters): static
    {
        $this->truncate = $characters === null ? null : max(1, $characters);

        return $this;
    }

    /**
     * Whether a cell's text may go on more lines (true) or stays on one (false); left unset, the table's style decides.
     */
    public function wrap(bool $wrap = true): static
    {
        $this->wrap = $wrap;

        return $this;
    }

    public function nowrap(): static
    {
        return $this->wrap(false);
    }

    /**
     * The cell's attributes: the HTML ones set on the column, with the wrapping asked by wrap()/nowrap().
     */
    public function getAttributesBag(): ComponentAttributeBag
    {
        $bag = new ComponentAttributeBag($this->getAttributes());

        return match ($this->wrap) {
            true => $bag->class('whitespace-normal break-words'),
            false => $bag->class('whitespace-nowrap'),
            null => $bag,
        };
    }

    /**
     * One row's cell attributes: getAttributesBag() with the tooltip() of that row on the cell's content.
     *
     * @internal Used by the package's views.
     */
    public function getCellAttributesBag(mixed $row): ComponentAttributeBag
    {
        $bag = $this->getAttributesBag();
        $tooltip = $this->getTooltip($this->value($row), $row);

        if ($tooltip === null) {
            return $bag;
        }

        // tallkit's tooltip script shows the text of this data attribute, on the box inside the cell.
        return $bag->merge(['container:'.app(TALLKit::class)->dataKey('tooltip') => $tooltip]);
    }

    public function getSortColumn(): ?string
    {
        return $this->sortColumn;
    }

    public function getSortAction(DataTableBuilder $builder): ?string
    {
        return $this->isSortable()
            // Shift-click adds the column to the sorts instead of sorting by it alone.
            ? 'sortDataTableBy('.Js::from($builder->key).', '.Js::from($this->getSortColumn()).', $event.shiftKey)'
            : null;
    }

    public function getSearchColumn(): ?string
    {
        return $this->searchColumn;
    }

    public function getSearchMode(): LikeMode|FullTextMode|null
    {
        return $this->searchMode;
    }

    public function getFilter(): ?Filter
    {
        return $this->filter;
    }

    public function isSortable(): bool
    {
        return $this->getSortColumn() !== null;
    }

    public function isSearchable(): bool
    {
        return $this->getSearchColumn() !== null;
    }

    public function isFilterable(): bool
    {
        return $this->getFilter() instanceof Filter;
    }

    public function value(mixed $row): mixed
    {
        return data_get($row, $this->getName());
    }

    /**
     * Like Action::hidden()/visible(), a closure included (it gets the column): whether the column starts hidden,
     * which the user can still change when the table lets them show and hide columns.
     */
    public function hidden(bool|Closure $hidden = true): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function visible(bool|Closure $visible = true): static
    {
        $this->hidden = $visible instanceof Closure ? fn (self $column): bool => ! $visible($column) : ! $visible;

        return $this;
    }

    public function isHidden(): bool
    {
        return $this->hidden instanceof Closure ? (bool) ($this->hidden)($this) : $this->hidden === true;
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
    /**
     * Lines the header, cells and summary up: 'left', 'center' or 'right'. Null is the column type's default.
     */
    public function align(?string $align): static
    {
        if ($align !== null && ! in_array($align, ['left', 'center', 'right'], true)) {
            throw new InvalidArgumentException("Column alignment [{$align}] must be left, center or right.");
        }

        $this->align = $align;

        return $this;
    }

    public function getAlign(): ?string
    {
        return $this->align ?? $this->defaultAlign();
    }

    protected function defaultAlign(): ?string
    {
        return null;
    }

    /**
     * A cell's tooltip: a fixed text, or a closure getting the value and the row (null shows none).
     */
    public function tooltip(string|Closure|null $tooltip): static
    {
        $this->tooltip = $tooltip;

        return $this;
    }

    public function getTooltip(mixed $value, mixed $row): ?string
    {
        $tooltip = $this->tooltip instanceof Closure ? ($this->tooltip)($value, $row) : $this->tooltip;

        return blank($tooltip) ? null : (string) $tooltip;
    }

    /**
     * A muted, smaller line under the cell's value (a project's client, a task's number): a text, or a closure
     * getting the value and the row. Escaped, and not exported; null or blank shows the value alone.
     */
    public function description(string|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDescription(mixed $value, mixed $row): ?string
    {
        $description = $this->description instanceof Closure ? ($this->description)($value, $row) : $this->description;

        return blank($description) ? null : (string) $description;
    }

    /**
     * What a cell shows, muted, for a null or blank value ('—', 'No due date'), through __(): a text, or a closure
     * getting the value and the row. 0 and false are values; the export keeps the empty value.
     */
    public function placeholder(string|Closure|null $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function getPlaceholder(mixed $value, mixed $row): ?string
    {
        $placeholder = $this->placeholder instanceof Closure ? ($this->placeholder)($value, $row) : $this->placeholder;

        return blank($placeholder) ? null : __((string) $placeholder);
    }

    /**
     * Whether a blank value of this row shows the placeholder(): not where the cell is a field to fill in.
     */
    protected function showsPlaceholder(mixed $row): bool
    {
        return true;
    }

    /**
     * The classes a cell's value takes for this row (a TextColumn's color()); null leaves it as it is.
     */
    protected function valueClasses(mixed $value, mixed $row): ?string
    {
        return null;
    }

    /**
     * False keeps the column out of the show/hide menu: the user always sees it.
     */
    public function toggleable(bool $toggleable = true): static
    {
        $this->toggleable = $toggleable;

        return $this;
    }

    public function isToggleable(): bool
    {
        return $this->toggleable;
    }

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

    /**
     * @param  array<string, mixed>  $data  More for the column's view to read (the package's rows pass an editable
     *                                      cell's $describedBy, the id of its error message).
     */
    public function build(mixed $row, array $data = []): string
    {
        $value = $original = $this->value($row);

        if ($this->formatter instanceof Closure) {
            $value = ($this->formatter)($value, $row, $this);
        }

        $placeholder = blank($value) && $this->showsPlaceholder($row) ? $this->getPlaceholder($original, $row) : null;

        $html = match (true) {
            $placeholder !== null => '<span class="text-zinc-400 dark:text-zinc-500">'.e($placeholder).'</span>',
            $this->view !== null => $this->clipped($this->makeView([
                ...$data,
                'value' => $value,
                'row' => $row,
                'column' => $this,
                // The row's value before formatUsing(): what a value-keyed map (BadgeColumn::colors()) reads. Last, so
                // a view() closure taking its data by position still gets value, row, column.
                'original' => $original,
            ])->render()),
            $value instanceof Htmlable => $this->clipped($value->toHtml()),
            default => $this->truncated($this->render($value)),
        };

        if ($placeholder === null && ($classes = $this->valueClasses($original, $row)) !== null) {
            $html = '<span class="'.e($classes).'">'.$html.'</span>';
        }

        if ($this->copyable && ! blank($content = $this->exportValue($row))) {
            $html = view('datatable::columns.copyable', [
                'html' => $html,
                'content' => $content,
            ])->render();
        }

        $description = $this->getDescription($original, $row);

        if ($description === null) {
            return $html;
        }

        return '<div>'.$html.'</div><div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">'.e($description).'</div>';
    }

    /**
     * $html cut to truncate() characters of text, the whole of it in the title.
     */
    protected function truncated(string $html): string
    {
        if ($this->truncate === null) {
            return $html;
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if (mb_strlen($text) <= $this->truncate) {
            return $html;
        }

        return '<span title="'.e($text).'">'.e(Str::limit($text, $this->truncate)).'</span>';
    }

    /**
     * Markup can't be cut by characters without breaking it: it is clipped to about truncate() characters wide
     * instead, with "..." where it overflows and its whole text in the title.
     */
    protected function clipped(string $html): string
    {
        if ($this->truncate === null) {
            return $html;
        }

        $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return '<span class="inline-block overflow-hidden text-ellipsis whitespace-nowrap align-bottom" style="max-width: min(100%, '.$this->truncate.'ch)" title="'.e($text).'">'.$html.'</span>';
    }

    /**
     * The value as text, the way it exports (an enum as its value, a list joined by commas), escaped.
     */
    protected function render(mixed $value): string
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return e($this->plainExportValue($value));
    }

    /**
     * The value as a view prints it: markup (an HtmlString from formatUsing()) as it is, anything else as the
     * text it exports (an enum as its value, a list joined by commas); a model throws, as it does on export.
     */
    public function displayValue(mixed $value): string|Htmlable
    {
        return $value instanceof Htmlable ? $value : (string) $this->plainExportValue($value);
    }

    /**
     * What $source gives for a value, the way BadgeColumn::colors() and IconColumn::icons() read it: a closure's
     * answer, else the array entry under the value (an enum by its value), else the enum's own $enumMethod().
     */
    protected function resolveForValue(null|array|Closure $source, string $enumMethod, mixed $value, mixed $row): mixed
    {
        if ($source instanceof Closure) {
            return $source($value, $row);
        }

        // A float key by its text: 1.0 finds the entry 1, and 1.9 none (PHP would truncate it to 1).
        $key = is_float($value) ? (string) $value : enum_value($value);

        if (is_array($source) && is_scalar($key) && array_key_exists($key, $source)) {
            return $source[$key];
        }

        if ($value instanceof UnitEnum && method_exists($value, $enumMethod)) {
            return $value->{$enumMethod}();
        }

        return null;
    }

    /**
     * A column named after a relation ("author") reads the related model itself, which would show (and export)
     * as its whole JSON: the column has to name the attribute to show, as a RelationColumn requires too.
     */
    protected function assertNotAModel(mixed $value): void
    {
        if ($value instanceof Model) {
            throw new LogicException(sprintf(
                'The data table column [%1$s] reads a [%2$s] model: name the attribute to show, like [%1$s.name], or use a RelationColumn.',
                $this->getName(),
                $value::class,
            ));
        }
    }

    /**
     * The value as it goes into an exported file or the clipboard (copyable()): plain, not escaped for HTML.
     * Guarding against formulas is each writer's job (an apostrophe in a CSV, a text cell in an XLSX), so the
     * clipboard gets the text exactly as the user sees it on screen.
     */
    public function exportValue(mixed $row): string|int|float|bool|null
    {
        $value = $this->value($row);

        if ($this->exporter instanceof Closure) {
            $value = ($this->exporter)($value, $row, $this);
        }

        return $this->plainExportValue($value);
    }

    /**
     * An enum as its value (what an import reads back), a date as Y-m-d H:i:s, a list joined by commas, markup
     * (an HtmlString from exportUsing()) as the text it shows, true and false as 1 and 0 (a CSV writes false as
     * nothing, which reads back as null).
     */
    protected function plainExportValue(mixed $value): string|int|float|bool|null
    {
        $this->assertNotAModel($value);

        return match (true) {
            is_array($value) => implode(', ', array_map(fn (mixed $item) => (string) $this->plainExportValue($item), $value)),
            is_bool($value) => (int) $value,
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof Htmlable => trim(html_entity_decode(strip_tags($value->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            $value instanceof Stringable => (string) $value,
            is_object($value) => (string) json_encode($value),
            default => $value,
        };
    }
}
