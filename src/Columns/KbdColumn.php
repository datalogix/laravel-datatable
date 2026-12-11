<?php

namespace Datalogix\DataTable\Columns;

/**
 * A keyboard key or a short code in a key box (tallkit's tk:kbd). With shortcut(), the value is a shortcut in
 * Alpine's syntax ("mod.k") shown with the keys of the user's platform (⌘K on a Mac, Ctrl+K elsewhere).
 */
class KbdColumn extends Column
{
    protected bool $shortcut = false;

    protected ?string $size = null;

    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    public function shortcut(bool $shortcut = true): static
    {
        $this->shortcut = $shortcut;

        return $this;
    }

    public function isShortcut(): bool
    {
        return $this->shortcut;
    }

    /**
     * xs, sm (the default), md, lg, xl, 2xl or 3xl.
     */
    public function size(?string $size): static
    {
        $this->size = $size;

        return $this;
    }

    public function getSize(): string
    {
        return $this->size ?? 'sm';
    }
}
