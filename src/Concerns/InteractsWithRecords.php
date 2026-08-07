<?php

namespace Datalogix\DataTable\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

trait InteractsWithRecords
{
    protected ?string $recordKeyName = null;

    public function recordKeyName(string $keyName): static
    {
        $this->recordKeyName = $keyName;

        return $this;
    }

    public function recordKey(mixed $row): mixed
    {
        if ($row instanceof Model) {
            if ($this->recordKeyName !== null) {
                return data_get($row, $this->recordKeyName);
            }

            return $row->getKey();
        }

        return data_get($row, $this->recordKeyName ?? 'id');
    }

    public function resolveRecord(mixed $recordKey): mixed
    {
        $query = $this->query();

        if ($this->recordKeyName !== null) {
            return $query->where($this->recordKeyName, $recordKey)->first();
        }

        return $query->whereKey($recordKey)->first();
    }

    public function resolveSelectedRecords(array $recordKeys): Collection
    {
        $recordKeys = array_values(array_filter(
            $recordKeys,
            static fn (mixed $key): bool => $key !== null && $key !== '',
        ));

        if ($recordKeys === []) {
            return collect();
        }

        $query = $this->query();
        $column = $this->recordKeyName ?? $query->getModel()->getKeyName();

        return $query->whereIn($column, $recordKeys)->get();
    }
}
