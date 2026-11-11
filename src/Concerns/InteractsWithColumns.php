<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Columns\Column;
use LogicException;
use TALLKit\TALLKit;

trait InteractsWithColumns
{
    /**
     * The narrowest a resizable column can ever be, in pixels.
     */
    public const COLUMN_MIN_WIDTH = 80;

    protected array $columns = [];

    protected bool $columnToggle = false;

    protected bool $columnDraggable = false;

    protected bool $columnResizable = false;

    protected bool $columnPinnable = false;

    protected ?int $columnMaxMinWidth = 400;

    public function column(Column $column): static
    {
        // The name keys the column everywhere: its cells, its filter, its sort, its stored width and order.
        foreach ($this->columns as $existing) {
            if ($existing->name() === $column->name()) {
                throw new LogicException("The data table already has a column named [{$column->name()}]. Give each column its own name.");
            }
        }

        if (($filter = $column->filter()) !== null) {
            $this->assertFilterNameIsFree($filter->name());
        }

        if ($model = $this->baseModel()) {
            $column->usingModel($model);
        }

        $this->columns[] = $column;

        return $this;
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function hasColumns(): bool
    {
        return $this->columns() !== [];
    }

    public function columnToggle(bool $enabled = true): static
    {
        $this->columnToggle = $enabled;

        return $this;
    }

    public function hasColumnToggle(): bool
    {
        return $this->columnToggle && count($this->columns()) > 1;
    }

    /**
     * Whether columns can be dragged unless a column says otherwise (see Column::draggable()).
     */
    public function columnDraggable(bool $enabled = true): static
    {
        $this->columnDraggable = $enabled;

        return $this;
    }

    /**
     * Dragging is on once at least two columns can be dragged: one column alone has nowhere to go.
     */
    public function hasColumnDraggable(): bool
    {
        return count($this->draggableColumnNames()) > 1;
    }

    public function isColumnDraggable(Column $column): bool
    {
        return $column->isDraggable($this->columnDraggable, $this->isColumnPinnable($column));
    }

    /**
     * @return list<string>
     */
    public function draggableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnDraggable($column));
    }

    /**
     * Whether columns can be resized unless a column says otherwise (see Column::resizable()).
     */
    public function columnResizable(bool $enabled = true): static
    {
        $this->columnResizable = $enabled;

        return $this;
    }

    public function hasColumnResizable(): bool
    {
        return $this->resizableColumnNames() !== [];
    }

    public function isColumnResizable(Column $column): bool
    {
        return $column->isResizable($this->columnResizable);
    }

    /**
     * @return list<string>
     */
    public function resizableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnResizable($column));
    }

    /**
     * Whether the user can pin and unpin columns (a pin button on the header) unless a column says otherwise (see
     * Column::pinnable()). Columns that start pinned are the ones marked sticky.
     */
    public function columnPinnable(bool $enabled = true): static
    {
        $this->columnPinnable = $enabled;

        return $this;
    }

    public function hasColumnPinnable(): bool
    {
        return $this->pinnableColumnNames() !== [];
    }

    public function isColumnPinnable(Column $column): bool
    {
        return $column->isPinnable($this->columnPinnable);
    }

    /**
     * @return list<string>
     */
    public function pinnableColumnNames(): array
    {
        return $this->columnNamesWhere(fn (Column $column) => $this->isColumnPinnable($column));
    }

    /**
     * The attributes that tie a cell written by hand (the filter row) to its column, the way the column and cell
     * components of the table do it for theirs: the key of the column, whether it starts hidden, whether it follows
     * the show/hide menu and whether it is pinned to the left edge (from the start, and when the user pins it).
     */
    public function columnCellAttributes(Column $column): array
    {
        return app(TALLKit::class)->tableColumnAttributes(
            $column->name(),
            toggleable: $this->hasColumnToggle(),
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
            fn (Column $column) => $column->name(),
            array_filter($this->columns(), $filter),
        ));
    }

    /**
     * A column can't be narrowed below its widest content, but a long text would make that impossible, so the
     * least width it can be narrowed to stops at this many pixels (the rest is cut off). Null, zero or a
     * negative number remove the ceiling; it never goes under the narrowest a column can be.
     */
    public function columnMaxMinWidth(?int $width): static
    {
        $this->columnMaxMinWidth = $width === null || $width <= 0
            ? null
            : max(static::COLUMN_MIN_WIDTH, $width);

        return $this;
    }

    public function getColumnMaxMinWidth(): ?int
    {
        return $this->columnMaxMinWidth;
    }

    /**
     * The columns that are not data columns: expand, select-all and actions.
     */
    public function fixedColumnsCount(): int
    {
        return ($this->hasActions() ? 1 : 0)
            + ($this->hasBulkActions() ? 1 : 0)
            + ($this->isExpandable() ? 1 : 0);
    }

    public function colspan(): int
    {
        return count($this->columns()) + $this->fixedColumnsCount();
    }
}
