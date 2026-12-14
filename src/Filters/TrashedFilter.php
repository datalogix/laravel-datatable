<?php

namespace Datalogix\DataTable\Filters;

use Datalogix\DataTable\DataTableState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use LogicException;

/**
 * The soft-deleted rows of the table's model: left out (nothing picked), along with the others, or alone. The table's
 * actions, cells and selection then reach them too (see InteractsWithRecords::recordsQuery()).
 */
class TrashedFilter extends SelectFilter
{
    public static function make(
        string $name = 'trashed',
        ?string $label = 'Deleted records',
        ?string $placeholder = 'Without deleted'
    ): static {
        return parent::make($name, $label, $placeholder);
    }

    protected function defaultView(): ?string
    {
        return 'datatable::filters.select';
    }

    protected function configure(): static
    {
        return $this
            ->options(['with' => 'With deleted', 'only' => 'Only deleted'])
            ->queryUsing(function (Builder $query, mixed $value): void {
                $query->withoutGlobalScope(SoftDeletingScope::class);

                if ($value === 'only') {
                    $query->whereNotNull($this->deletedAtColumn($query->getModel()));
                }
            });
    }

    public function multiple(bool $multiple = true): static
    {
        return $multiple ? throw new LogicException('A TrashedFilter picks one value: with deleted, only deleted or neither.') : $this;
    }

    public function getOptions(): array
    {
        return array_map(static fn (string $label): string => __($label), parent::getOptions());
    }

    public function apply(Builder $query, DataTableState $state): void
    {
        // Said as soon as the table shows, not once the user picks an option.
        $this->deletedAtColumn($query->getModel());

        parent::apply($query, $state);
    }

    protected function deletedAtColumn(Model $model): string
    {
        return method_exists($model, 'getQualifiedDeletedAtColumn')
            ? $model->getQualifiedDeletedAtColumn()
            : throw new LogicException('A TrashedFilter needs a model that uses SoftDeletes: ['.$model::class."] doesn't.");
    }
}
