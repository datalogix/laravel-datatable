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

    /**
     * Adds bulk actions, in order: ->bulkAction(BulkAction::make('archive'), BulkAction::delete()).
     */
    public function bulkAction(BulkAction ...$bulkActions): static
    {
        foreach ($bulkActions as $bulkAction) {
            $this->addBulkAction($bulkAction);
        }

        return $this;
    }

    protected function addBulkAction(BulkAction $bulkAction): void
    {
        if ($this->findBulkAction($bulkAction->getName())) {
            throw new LogicException("The data table already has a bulk action named [{$bulkAction->getName()}]. Give each bulk action its own name.");
        }

        $this->bulkActions[] = $bulkAction;
        $this->visibleBulkActions = null;
    }

    public function getBulkActions(): array
    {
        return $this->bulkActions;
    }

    /**
     * Whether the user has a bulk action to run: with all of them hidden, the selection would lead nowhere.
     */
    public function hasBulkActions(): bool
    {
        return $this->getVisibleBulkActions() !== [];
    }

    /**
     * @return list<BulkAction>
     */
    public function getVisibleBulkActions(): array
    {
        return $this->visibleBulkActions ??= array_values(array_filter(
            $this->bulkActions,
            fn (BulkAction $bulkAction) => $bulkAction->isVisible() && $bulkAction->isRunnable(),
        ));
    }

    /**
     * @internal Used by the package itself (views, Livewire traits, jobs): not part of the public API.
     */
    public function findBulkAction(string $name): ?BulkAction
    {
        foreach ($this->bulkActions as $bulkAction) {
            if ($bulkAction->getName() === $name) {
                return $bulkAction;
            }
        }

        return null;
    }
}
