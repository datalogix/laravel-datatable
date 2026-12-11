<?php

namespace Datalogix\DataTable\Actions;

use Closure;
use Illuminate\Support\Enumerable;

class BulkAction extends BaseAction
{
    protected bool|Closure $visible = true;

    protected bool $keepSelection = false;

    public static function delete(): static
    {
        return static::make(name: 'delete', label: 'Delete selected', icon: 'trash')
            ->variant('danger')
            ->confirm("This action can't be undone.");
    }

    /**
     * Only a confirm() or authorize() closure looks at the selected records: a fixed message doesn't
     * need them loaded just to be shown.
     */
    public function needsRecordsToConfirm(): bool
    {
        return $this->confirm instanceof Closure || $this->authorizeUsing instanceof Closure;
    }

    /**
     * Like Action::visible(), for the bulk bar: a closure gets the action, and runs on every render.
     */
    public function visible(bool|Closure $visible = true): static
    {
        $this->visible = $visible;

        return $this;
    }

    public function hidden(bool|Closure $hidden = true): static
    {
        $this->visible = is_bool($hidden) ? ! $hidden : fn (self $action) => ! $hidden($action);

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->visible instanceof Closure ? (bool) ($this->visible)($this) : $this->visible;
    }

    /**
     * Leaves the rows selected once the action has run, for another action on them; by default the
     * selection is cleared.
     */
    public function keepSelection(bool $keepSelection = true): static
    {
        $this->keepSelection = $keepSelection;

        return $this;
    }

    public function shouldKeepSelection(): bool
    {
        return $this->keepSelection;
    }

    public function getConfirmMessage(Enumerable $records): ?string
    {
        return $this->resolveConfirmMessage($records);
    }

    public function invoke(object $component, Enumerable $records): mixed
    {
        return $this->invokeWith($component, $records);
    }
}
