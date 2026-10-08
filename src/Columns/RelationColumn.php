<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;

class RelationColumn extends Column
{
    protected ?int $max = null;

    protected ?string $attribute = null;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    /**
     * Caps how many items are shown before the rest collapse into a "+N" chip. Null (the
     * default) shows every item.
     */
    public function max(?int $max): static
    {
        $this->max = $max;

        return $this;
    }

    /**
     * What to show of each related record: ->attribute('name') lists the names of the tags.
     */
    public function attribute(?string $attribute): static
    {
        $this->attribute = $attribute;

        return $this;
    }

    /**
     * The related records as the list of texts shown (and exported), one per record.
     *
     * @return array<int, string>
     */
    public function value(mixed $row): mixed
    {
        return Collection::wrap(parent::value($row))
            ->map(fn (mixed $item): string => $this->itemText($item))
            ->values()
            ->all();
    }

    protected function itemText(mixed $item): string
    {
        if ($this->attribute !== null) {
            return (string) data_get($item, $this->attribute);
        }

        // A model cast to string is its whole JSON: never what anyone wants to see in a cell.
        if ($item instanceof Model) {
            throw new LogicException("The [{$this->name()}] RelationColumn lists models: pick what to show of each with ->attribute(), like ->attribute('name').");
        }

        return (string) $item;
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
