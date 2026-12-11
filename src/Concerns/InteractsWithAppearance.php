<?php

namespace Datalogix\DataTable\Concerns;

/**
 * Shortcuts for the looks of tallkit's <tk:table>, set as its attributes like the config's `table` ones.
 */
trait InteractsWithAppearance
{
    /**
     * Less padding in every cell.
     */
    public function dense(bool $dense = true): static
    {
        return $this->withAttribute('dense', $dense);
    }

    public function striped(bool $striped = true): static
    {
        return $this->withAttribute('striped', $striped);
    }

    /**
     * A header that stays at the top while the rows scroll: give the scroll area a height for that,
     * ->withAttribute('area:class', 'max-h-96').
     */
    public function stickyHeader(bool $sticky = true): static
    {
        return $this->withAttribute('sticky', $sticky);
    }

    public function isDense(): bool
    {
        return (bool) ($this->getAttributes()['dense'] ?? false);
    }

    public function isStriped(): bool
    {
        return (bool) ($this->getAttributes()['striped'] ?? false);
    }

    public function hasStickyHeader(): bool
    {
        return (bool) ($this->getAttributes()['sticky'] ?? false);
    }
}
