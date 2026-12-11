<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\Filters\Filter;
use LogicException;
use TALLKit\TALLKit;

trait InteractsWithColumns
{
    /**
     * The narrowest a resizable column can ever be, in pixels.
     */
    public const COLUMN_MIN_WIDTH = 80;

    protected array $columns = [];

    protected bool $toggleableColumns = false;

    protected bool $draggableColumns = false;

    protected bool $resizableColumns = false;

    protected bool $pinnableColumns = false;

    protected ?int $columnMinWidthCap = 400;

    /**
     * Adds columns, in order: ->column(TextColumn::make('title'), DateColumn::make('created_at')).
     */
    public function column(Column ...$columns): static
    {
        foreach ($columns as $column) {
            $this->addColumn($column);
        }

        return $this;
    }

    protected function addColumn(Column $column): void
    {
        // The name keys the column everywhere: its cells, its filter, its sort, its stored width and order.
        foreach ($this->columns as $existing) {
            if ($existing->getName() === $column->getName()) {
                throw new LogicException("The data table already has a column named [{$column->getName()}]. Give each column its own name.");
            }
        }

        if (($filter = $column->getFilter()) instanceof Filter) {
            $this->assertFilterNameIsFree($filter->getName());
        }

        if ($model = $this->baseModel()) {
            $column->usingModel($model);
        }

        $column->usingTable($this);
        $this->columns[] = $column;
    }

    public function getColumns(): array
    {
        return $this->columns;
    }

    public function hasColumns(): bool
    {
        return $this->getColumns() !== [];
    }

    public function toggleableColumns(bool $enabled = true): static
    {
        $this->toggleableColumns = $enabled;

        return $this;
    }

    public function hasToggleableColumns(): bool
    {
        return $this->toggleableColumns && count($this->getColumns()) > 1;
    }

    /**
     * Whether columns can be dragged unless a column says otherwise (see Column::draggable()).
     */
    public function draggableColumns(bool $enabled = true): static
    {
        $this->draggableColumns = $enabled;

        return $this;
    }

    /**
     * Dragging is on once at least two columns can be dragged: one column alone has nowhere to go.
     */
    public function hasDraggableColumns(): bool
    {
        return count($this->draggableColumnNames()) > 1;
    }

    public function isColumnDraggable(Column $column): bool
    {
        return $column->isDraggable($this->draggableColumns, $this->isColumnPinnable($column));
    }

    /**
     * @return list<string>
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function draggableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnDraggable($column));
    }

    /**
     * Whether columns can be resized unless a column says otherwise (see Column::resizable()).
     */
    public function resizableColumns(bool $enabled = true): static
    {
        $this->resizableColumns = $enabled;

        return $this;
    }

    public function hasResizableColumns(): bool
    {
        return $this->resizableColumnNames() !== [];
    }

    public function isColumnResizable(Column $column): bool
    {
        return $column->isResizable($this->resizableColumns);
    }

    /**
     * @return list<string>
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function resizableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnResizable($column));
    }

    /**
     * Whether the user can pin and unpin columns (a pin button on the header) unless a column says otherwise (see
     * Column::pinnable()). Columns that start pinned are the ones marked sticky.
     */
    public function pinnableColumns(bool $enabled = true): static
    {
        $this->pinnableColumns = $enabled;

        return $this;
    }

    public function hasPinnableColumns(): bool
    {
        return $this->pinnableColumnNames() !== [];
    }

    public function isColumnToggleable(Column $column): bool
    {
        return $this->hasToggleableColumns() && $column->isToggleable();
    }

    public function isColumnPinnable(Column $column): bool
    {
        return $column->isPinnable($this->pinnableColumns);
    }

    /**
     * @return list<string>
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function pinnableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnPinnable($column));
    }

    /**
     * The attributes that tie a cell written by hand (the filter row) to its column, the way the column and cell
     * components of the table do it for theirs: the key of the column, whether it starts hidden, whether it follows
     * the show/hide menu and whether it is pinned to the left edge (from the start, and when the user pins it).
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function columnCellAttributes(Column $column): array
    {
        return app(TALLKit::class)->tableColumnAttributes(
            $column->getName(),
            toggleable: $this->isColumnToggleable($column),
            hidden: $column->isHidden(),
            sticky: $column->isSticky() ? 'left' : null,
            pinnable: $this->isColumnPinnable($column),
        )->getAttributes();
    }

    /**
     * @param  callable(Column): bool  $filter
     * @return list<string>
     */
    protected function columnNamesWhere(callable $filter): array
    {
        return array_values(array_map(
            fn (Column $column) => $column->getName(),
            array_filter($this->getColumns(), $filter),
        ));
    }

    /**
     * A column can't be narrowed below its widest content, but a long text would make that impossible, so the
     * least width it can be narrowed to stops at this many pixels (the rest is cut off). Null, zero or a
     * negative number remove the ceiling; it never goes under the narrowest a column can be.
     */
    public function columnMinWidthCap(?int $width): static
    {
        $this->columnMinWidthCap = $width === null || $width <= 0
            ? null
            : max(static::COLUMN_MIN_WIDTH, $width);

        return $this;
    }

    public function getColumnMinWidthCap(): ?int
    {
        return $this->columnMinWidthCap;
    }

    /**
     * The columns that are not data columns: expand, select-all and actions.
     *
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function fixedColumnsCount(): int
    {
        return ($this->hasActions() ? 1 : 0)
            + ($this->hasBulkActions() ? 1 : 0)
            + ($this->isExpandable() ? 1 : 0);
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function colspan(): int
    {
        return count($this->getColumns()) + $this->fixedColumnsCount();
    }
}
