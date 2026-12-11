<?php

namespace Datalogix\DataTable\Columns;

use Closure;
use TALLKit\TALLKit;

class LinkColumn extends Column
{
    protected null|string|Closure $url = null;

    protected bool $external = false;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function url(string|Closure $url): static
    {
        $this->url = $url;

        return $this;
    }

    /**
     * Opens the link in a new tab, as tallkit's external links do (with rel="noopener noreferrer").
     */
    public function external(bool $external = true): static
    {
        $this->external = $external;

        return $this;
    }

    public function isExternal(): bool
    {
        return $this->external;
    }

    /**
     * $value is the row's own, not what formatUsing() made of it to show: formatting the text never moves the link.
     */
    public function getUrl(mixed $value, mixed $row): ?string
    {
        $url = match (true) {
            $this->url instanceof Closure => ($this->url)($value, $row),
            is_string($this->url) => $this->url,
            default => $value,
        };

        return app(TALLKit::class)->safeHref($url);
    }
}
