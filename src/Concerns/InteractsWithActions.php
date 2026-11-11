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

    public function action(Action $action): static
    {
        // The name is how the button finds its action on the server: a second one by that name would never run.
        if ($this->findAction($action->name())) {
            throw new LogicException("The data table already has an action named [{$action->name()}]. Give each action its own name.");
        }

        $this->actions[] = $action;

        return $this;
    }

    public function actions(): array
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

    public function shouldUseActionsDropdownForCount(int $visibleActionsCount): bool
    {
        return $this->actionsDropdownThreshold !== null && $visibleActionsCount >= $this->actionsDropdownThreshold;
    }

    public function findAction(string $name): ?Action
    {
        foreach ($this->actions as $action) {
            if ($action->name() === $name) {
                return $action;
            }
        }

        return null;
    }
}
