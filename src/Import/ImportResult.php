<?php

namespace Datalogix\DataTable\Import;

/**
 * @phpstan-consistent-constructor
 */
class ImportResult
{
    public function __construct(
        public readonly int $processed = 0,
        public readonly int $created = 0,
        public readonly int $updated = 0,
        public readonly int $errorCount = 0,
        public readonly bool $rolledBack = false,
    ) {}

    public function withChunk(int $processed, int $created, int $updated, int $errorCount): static
    {
        return new static(
            processed: $this->processed + $processed,
            created: $this->created + $created,
            updated: $this->updated + $updated,
            errorCount: $this->errorCount + $errorCount,
        );
    }

    /**
     * An atomic import that had errors: every write was undone, so nothing was created or updated.
     */
    public function rolledBack(): static
    {
        return new static(processed: $this->processed, errorCount: $this->errorCount, rolledBack: true);
    }

    public function hasErrors(): bool
    {
        return $this->errorCount > 0;
    }
}
