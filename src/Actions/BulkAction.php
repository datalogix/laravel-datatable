<?php

namespace Datalogix\DataTable\Actions;

use Closure;
use Illuminate\Support\Collection;

class BulkAction extends BaseAction
{
    public static function delete(): static
    {
        return static::make(name: 'delete', label: 'Delete Selected', icon: 'trash')->variant('danger');
    }

    /**
     * Only a confirm() or authorize() closure looks at the selected records: a fixed message doesn't
     * need them loaded just to be shown.
     */
    public function needsRecordsToConfirm(): bool
    {
        return $this->confirm instanceof Closure || $this->authorizeUsing !== null;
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
