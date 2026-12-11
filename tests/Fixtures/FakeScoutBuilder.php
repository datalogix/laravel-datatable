<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Illuminate\Support\Collection;

/**
 * The part of Laravel\Scout\Builder applyScoutSearch() uses: $limit, take() and keys().
 */
class FakeScoutBuilder
{
    public ?int $limit = null;

    public function __construct(protected array $keys) {}

    public function take(int $limit): static
    {
        $this->limit = $limit;

        return $this;
    }

    public function keys(): Collection
    {
        return collect($this->keys);
    }
}
