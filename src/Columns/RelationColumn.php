<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;

class RelationColumn extends Column
{
    protected ?int $max = null;

    protected ?string $attribute = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * Caps how many items are shown before the rest collapse into a "+N" chip. Null (the
     * default) shows every item.
     */
    public function max(?int $max): static
    {
        // take(0) or take(-1) would list nothing, or every record but the last, and count them all as more.
        $this->max = $max === null ? null : max(1, $max);

        return $this;
    }

    /**
     * What to show of each related record: ->attribute('name') lists the names of the tags, and what sortable(),
     * searchable() and filterable() match, called before or after it ("tags.name").
     */
    public function attribute(?string $attribute): static
    {
        $previous = $this->queryColumn();
        $this->attribute = $attribute;
        $current = $this->queryColumn();

        if ($this->sortColumn === $previous) {
            $this->sortColumn = $current;
        }

        if ($this->searchColumn === $previous) {
            $this->searchColumn = $current;
        }

        if ($this->filter?->getColumn() === $previous) {
            $this->filter->column($current);
        }

        return $this;
    }

    public function queryColumn(): string
    {
        return $this->attribute === null ? $this->name() : $this->name().'.'.$this->attribute;
    }

    /**
     * The related records as the list of texts shown (and exported), one per record.
     *
     * @return array<int, string>
     */
    public function value(mixed $row): mixed
    {
        // An item with nothing to show (a tag without a name) would be an empty badge.
        return Collection::wrap(parent::value($row))
            ->map(fn (mixed $item): string => $this->itemText($item))
            ->filter(fn (string $text): bool => trim($text) !== '')
            ->values()
            ->all();
    }

    protected function itemText(mixed $item): string
    {
        if ($this->attribute !== null) {
            $item = data_get($item, $this->attribute);
        } elseif ($item instanceof Model) {
            // A model cast to string is its whole JSON: never what anyone wants to see in a cell.
            throw new LogicException("The [{$this->name()}] RelationColumn lists models: pick what to show of each with ->attribute(), like ->attribute('name').");
        }

        // As it exports: an enum as its value, a date as Y-m-d H:i:s.
        return (string) $this->plainExportValue($item);
    }

    public function items(mixed $value): Collection
    {
        return Collection::wrap($value)->map(fn (mixed $item) => (string) $item);
    }

    public function visibleItems(mixed $value): Collection
    {
        $items = $this->items($value);

        return $this->max === null ? $items : $items->take($this->max);
    }

    public function remaining(mixed $value): int
    {
        if ($this->max === null) {
            return 0;
        }

        return max(0, $this->items($value)->count() - $this->max);
    }
}
