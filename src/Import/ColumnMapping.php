<?php

namespace Datalogix\DataTable\Import;

class ColumnMapping
{
    public function __construct(
        protected array $mapping,
        protected array $allowedFields
    ) {}

    public function fieldFor(string $header): ?string
    {
        $field = $this->mapping[$header] ?? null;

        if ($field === null || $field === '') {
            return null;
        }

        return in_array($field, $this->allowedFields, true) ? $field : null;
    }

    public function toArray(): array
    {
        return $this->mapping;
    }

    public function mapRow(array $row): array
    {
        $mapped = [];

        foreach ($row as $header => $value) {
            $field = $this->fieldFor((string) $header);

            if ($field !== null) {
                $mapped[$field] = $value;
            }
        }

        return $mapped;
    }

    public function mappedFields(): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $header): ?string => $this->fieldFor($header),
            array_map('strval', array_keys($this->mapping)),
        ))));
    }

    public function duplicateTargets(): array
    {
        $counts = [];

        foreach (array_map('strval', array_keys($this->mapping)) as $header) {
            $field = $this->fieldFor($header);

            if ($field === null) {
                continue;
            }

            $counts[$field] = ($counts[$field] ?? 0) + 1;
        }

        return array_keys(array_filter($counts, static fn (int $count): bool => $count > 1));
    }
}
