<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

trait InteractsWithExpandableRows
{
    protected ?Closure $rowExpansionCallback = null;

    public function expandable(Closure $callback): static
    {
        $this->rowExpansionCallback = $callback;

        return $this;
    }

    public function isExpandable(): bool
    {
        return $this->rowExpansionCallback !== null;
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function buildRowExpansion(mixed $row): string
    {
        $value = ($this->rowExpansionCallback)($row);

        if ($value instanceof View) {
            return $value->render();
        }

        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        return e((string) $value);
    }
}
