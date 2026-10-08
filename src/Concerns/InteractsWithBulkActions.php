<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use LogicException;

trait InteractsWithBulkActions
{
    protected array $bulkActions = [];

    public function bulkAction(BulkAction $bulkAction): static
    {
        if ($this->findBulkAction($bulkAction->name())) {
            throw new LogicException("The data table already has a bulk action named [{$bulkAction->name()}]. Give each bulk action its own name.");
        }

        $this->bulkActions[] = $bulkAction;

        return $this;
    }

    public function bulkActions(): array
    {
        return $this->bulkActions;
    }

    /**
     * Whether the user has a bulk action to run: with all of them hidden, the selection would lead nowhere.
     */
    public function hasBulkActions(): bool
    {
        foreach ($this->bulkActions as $bulkAction) {
            if ($bulkAction->isVisible()) {
                return true;
            }
        }

        return false;
    }

    public function findBulkAction(string $name): ?BulkAction
    {
        foreach ($this->bulkActions as $bulkAction) {
            if ($bulkAction->name() === $name) {
                return $bulkAction;
            }
        }

        return null;
    }
}
