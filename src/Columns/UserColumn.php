<?php

namespace Datalogix\DataTable\Columns;

use Illuminate\Database\Eloquent\Model;

/**
 * A user's avatar, name and email: the related user the column names (UserColumn::make('author')), or the row
 * itself on a table of users, where the column names one of its attributes (UserColumn::make('name')).
 */
class UserColumn extends Column
{
    protected function configure(): static
    {
        return $this->view($this->resolveView());
    }

    public function user(mixed $value, mixed $row): mixed
    {
        return $value instanceof Model || is_array($value) ? $value : $row;
    }

    /**
     * The related user exports as its name.
     */
    protected function plainExportValue(mixed $value): string|int|float|bool|null
    {
        return parent::plainExportValue($value instanceof Model ? data_get($value, 'name') : $value);
    }
}
