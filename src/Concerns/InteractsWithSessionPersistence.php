<?php

namespace Datalogix\DataTable\Concerns;

trait InteractsWithSessionPersistence
{
    protected bool $persistState = true;

    /**
     * Whether the table's sorts, page, per-page, search and filters are also kept in the session, not just
     * the URL. The URL still wins whenever it carries a value (a bookmarked or shared link behaves the same
     * for everyone); the session only fills in for a fresh visit with no query string of its own, so the
     * table comes back the way the user left it instead of resetting.
     */
    public function persistState(bool $enabled = true): static
    {
        $this->persistState = $enabled;

        return $this;
    }

    public function hasPersistState(): bool
    {
        return $this->persistState;
    }
}
