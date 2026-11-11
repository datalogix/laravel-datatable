<?php

namespace Datalogix\DataTable\Concerns;

use Datalogix\DataTable\Actions\BulkAction;
use LogicException;

trait InteractsWithBulkActions
{
    protected array $bulkActions = [];

    /**
     * visibleBulkActions() as last worked out: it is asked many times a render, and runs every visible() closure.
     */
    protected ?array $visibleBulkActions = null;

    public function bulkAction(BulkAction $bulkAction): static
    {
        if ($this->findBulkAction($bulkAction->name())) {
            throw new LogicException("The data table already has a bulk action named [{$bulkAction->name()}]. Give each bulk action its own name.");
        }

        $this->bulkActions[] = $bulkAction;
        $this->visibleBulkActions = null;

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
        return $this->visibleBulkActions() !== [];
    }

    /**
     * @return list<BulkAction>
     */
    public function visibleBulkActions(): array
    {
        return $this->visibleBulkActions ??= array_values(array_filter(
            $this->bulkActions,
            fn (BulkAction $bulkAction) => $bulkAction->isVisible() && $bulkAction->isRunnable(),
        ));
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
