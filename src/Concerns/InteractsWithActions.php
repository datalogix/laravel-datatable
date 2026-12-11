<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Actions\Action;
use LogicException;

trait InteractsWithActions
{
    protected array $actions = [];

    /**
     * From how many actions a row shows them in a menu; null shows them inline.
     */
    protected ?int $actionsDropdownThreshold = null;

    /**
     * Adds row actions, in order: ->action(Action::edit(), Action::delete()).
     */
    public function action(Action ...$actions): static
    {
        foreach ($actions as $action) {
            $this->addAction($action);
        }

        return $this;
    }

    protected function addAction(Action $action): void
    {
        // The name is how the button finds its action on the server: a second one by that name would never run.
        if ($this->findAction($action->getName())) {
            throw new LogicException("The data table already has an action named [{$action->getName()}]. Give each action its own name.");
        }

        $this->actions[] = $action;
    }

    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * Whether the table has an action column: whether an action shows is then up to each row.
     */
    public function hasActions(): bool
    {
        foreach ($this->actions as $action) {
            if ($action->isRunnable()) {
                return true;
            }
        }

        return false;
    }

    public function actionsAsDropdown(int $threshold = 3): static
    {
        $this->actionsDropdownThreshold = max(1, $threshold);

        return $this;
    }

    public function actionsInline(): static
    {
        $this->actionsDropdownThreshold = null;

        return $this;
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function shouldUseActionsDropdownForCount(int $visibleActionsCount): bool
    {
        return $this->actionsDropdownThreshold !== null && $visibleActionsCount >= $this->actionsDropdownThreshold;
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function findAction(string $name): ?Action
    {
        foreach ($this->actions as $action) {
            if ($action->getName() === $name) {
                return $action;
            }
        }

        return null;
    }
}
