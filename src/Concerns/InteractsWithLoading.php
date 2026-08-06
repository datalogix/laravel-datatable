<?php

namespace Datalogix\DataTable\Concerns;

trait InteractsWithLoading
{
    protected string|bool $loading;

    public function loading(string|bool $loading): static
    {
        $this->loading = $loading;

        return $this;
    }

    public function getLoadingIndicator(): bool|string
    {
        return $this->loading;
    }
}
