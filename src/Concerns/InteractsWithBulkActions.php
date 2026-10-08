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

    public function hasBulkActions(): bool
    {
        return $this->bulkActions() !== [];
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
