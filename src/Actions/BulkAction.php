<?php

namespace Datalogix\DataTable\Actions;

use Illuminate\Support\Collection;

class BulkAction extends BaseAction
{
    public static function delete(): static
    {
        return static::make(name: 'delete', label: 'Delete Selected', icon: 'trash')->variant('danger');
    }

    public function getConfirmMessage(Collection $records): ?string
    {
        return $this->resolveConfirmMessage($records);
    }

    public function invoke(object $component, Collection $records): mixed
    {
        return $this->invokeWith($component, $records);
    }
}
