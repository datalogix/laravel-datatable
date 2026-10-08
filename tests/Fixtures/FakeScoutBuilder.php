<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Illuminate\Support\Collection;

class FakeScoutBuilder
{
    public bool $callbackReceived = false;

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

    public function markCallbackReceived(): void
    {
        $this->callbackReceived = true;
    }
}
