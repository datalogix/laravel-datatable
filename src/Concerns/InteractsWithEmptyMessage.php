<?php

namespace Datalogix\DataTable\Concerns;

trait InteractsWithEmptyMessage
{
    protected string $emptyMessage;

    public function emptyMessage(string $message): static
    {
        $this->emptyMessage = $message;

        return $this;
    }

    public function getEmptyMessage(): string
    {
        return $this->emptyMessage;
    }
}
