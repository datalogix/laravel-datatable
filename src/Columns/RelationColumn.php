<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use LogicException;

class RelationColumn extends Column
{
    protected ?int $limit = null;

    protected ?string $attribute = null;

    protected bool $avatars = false;

    protected ?string $color = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * Caps how many items are shown before the rest collapse into a "+N" chip. Null (the
     * default) shows every item.
     */
    public function limit(?int $limit): static
    {
        // take(0) or take(-1) would list nothing, or every record but the last, and count them all as more.
        $this->limit = $limit === null ? null : max(1, $limit);

        return $this;
    }

    /**
     * What to show of each related record: ->attribute('name') lists the names of the tags, and what sortable(),
     * searchable() and filterable() match, called before or after it ("tags.name").
     */
    public function attribute(?string $attribute): static
    {
        $previous = $this->getQueryColumn();
        $this->attribute = $attribute;
        $this->moveQueriesFrom($previous);

        return $this;
    }

    public function getQueryColumn(): string
    {
        return $this->attribute === null ? $this->getName() : $this->getName().'.'.$this->attribute;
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
            throw new LogicException("The [{$this->getName()}] RelationColumn lists models: pick what to show of each with ->attribute(), like ->attribute('name').");
        }

        // As it exports: an enum as its value, a date as Y-m-d H:i:s.
        return (string) $this->plainExportValue($item);
    }

    public function getItems(mixed $value): Collection
    {
        return Collection::wrap($value)->map(fn (mixed $item): string|Htmlable => $this->displayValue($item));
    }

    public function getVisibleItems(mixed $value): Collection
    {
        $items = $this->getItems($value);

        return $this->limit === null ? $items : $items->take($this->limit);
    }

    /**
     * The items as overlapping avatars with their initials (the people of a team...), limit() of them and a
     * "+N" for the rest, instead of badges.
     */
    public function avatars(bool $avatars = true): static
    {
        $this->avatars = $avatars;

        return $this;
    }

    public function hasAvatars(): bool
    {
        return $this->avatars;
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }

    /**
     * The badges' color name ('blue'...); null is tallkit's neutral gray.
     */
    public function color(?string $color): static
    {
        $this->color = $color;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function getRemainingCount(mixed $value): int
    {
        if ($this->limit === null) {
            return 0;
        }

        return max(0, $this->getItems($value)->count() - $this->limit);
    }
}
