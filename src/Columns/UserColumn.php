<?php

namespace Datalogix\DataTable\Columns;

use Datalogix\DataTable\Support\RelationPath;
use Illuminate\Database\Eloquent\Model;

/**
 * A user's avatar, name and email: the related user the column names (UserColumn::make('author')), or the row
 * itself on a table of users, where the column names one of its attributes (UserColumn::make('name')).
 */
class UserColumn extends Column
{
    /**
     * Whether the column names a relation of the table's model, as usingModel() found out.
     */
    protected bool $relation = false;

    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    /**
     * On a relation ("author"), sortable(), searchable() and filterable() go by the user's name ("author.name"),
     * called before or after the table gets its model: the relation itself is no column to query.
     */
    public function usingModel(Model $model): static
    {
        if ($this->relation || RelationPath::relationPrefix($model, $this->name()) !== $this->name()) {
            return $this;
        }

        $previous = $this->queryColumn();
        $this->relation = true;
        $current = $this->queryColumn();

        if ($this->sortColumn === $previous) {
            $this->sortColumn = $current;
        }

        if ($this->searchColumn === $previous) {
            $this->searchColumn = $current;
        }

        if ($this->filter?->getColumn() === $previous) {
            $this->filter->column($current);
        }

        return $this;
    }

    public function queryColumn(): string
    {
        return $this->relation ? $this->name().'.name' : $this->name();
    }

    /**
     * The related user, or the row itself when the column names one of its attributes: a relation with no
     * user (a post without an author) is nobody, never the row.
     */
    public function user(mixed $value, mixed $row): mixed
    {
        if ($value instanceof Model || is_array($value)) {
            return $value;
        }

        $isRelation = $this->relation || ($row instanceof Model && RelationPath::relationPrefix($row, $this->name()) !== null);

        return $isRelation ? null : $row;
    }

    /**
     * The related user exports as its name.
     */
    protected function plainExportValue(mixed $value): string|int|float|bool|null
    {
        return parent::plainExportValue($value instanceof Model ? data_get($value, 'name') : $value);
    }
}
