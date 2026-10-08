<?php

namespace Datalogix\DataTable\Columns;

use Closure;
use Datalogix\DataTable\Support\SafeUrl;

class LinkColumn extends Column
{
    protected null|string|Closure $url = null;

    protected ?string $target = null;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function url(string|Closure $url): static
    {
        $this->url = $url;

        return $this;
    }

    public function target(?string $target = '_blank'): static
    {
        $this->target = $target;

        return $this;
    }

    public function getTarget(): ?string
    {
        return $this->target;
    }

    /**
     * $value is the row's own, not what formatUsing() made of it to show: formatting the text never moves the link.
     */
    public function resolveUrl(mixed $value, mixed $row): ?string
    {
        return SafeUrl::sanitize(match (true) {
            $this->url instanceof Closure => ($this->url)($value, $row),
            is_string($this->url) => $this->url,
            default => $value,
        });
    }
}
