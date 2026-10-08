<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Actions\Action;
use InvalidArgumentException;
use LogicException;

trait InteractsWithActions
{
    protected array $actions = [];

    protected string $actionsDisplay = 'inline';

    protected int $actionsDropdownThreshold = 3;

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

    public function hasActions(): bool
    {
        return $this->actions() !== [];
    }

    public function actionsDisplay(string $mode, int $dropdownThreshold = 3): static
    {
        $this->actionsDisplay = in_array($mode, ['inline', 'dropdown'], true)
            ? $mode
            : throw new InvalidArgumentException("The actions display [{$mode}] is not valid: use [inline] or [dropdown].");
        $this->actionsDropdownThreshold = max(1, $dropdownThreshold);

        return $this;
    }

    public function actionsAsDropdown(int $threshold = 3): static
    {
        return $this->actionsDisplay('dropdown', $threshold);
    }

    public function actionsInline(): static
    {
        return $this->actionsDisplay('inline');
    }

    public function shouldUseActionsDropdownForCount(int $visibleActionsCount): bool
    {
        if ($this->actionsDisplay !== 'dropdown') {
            return false;
        }

        return $visibleActionsCount >= $this->actionsDropdownThreshold;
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
