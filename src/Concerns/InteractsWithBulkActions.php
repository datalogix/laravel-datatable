<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Actions\BulkAction;

trait InteractsWithBulkActions
{
    protected array $bulkActions = [];

    public function bulkAction(BulkAction $bulkAction): static
    {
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
