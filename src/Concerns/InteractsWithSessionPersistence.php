<?php

namespace Datalogix\DataTable\Concerns;

trait InteractsWithSessionPersistence
{
    protected bool $persistState = true;

    protected ?string $persistKey = null;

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

    /**
     * Tells apart what two instances of one component remember (its state in the session, its column layout in
     * the browser): <livewire:posts :category="1" /> and :category="2" on one page would otherwise share them.
     * Give each one its own key, such as ->persistKey("category-{$this->category}").
     */
    public function persistKey(?string $key): static
    {
        $this->persistKey = $key === '' ? null : $key;

        return $this;
    }

    public function getPersistKey(): ?string
    {
        return $this->persistKey;
    }
}
