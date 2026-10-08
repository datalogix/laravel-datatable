<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportDefinition;
use Datalogix\DataTable\Import\Readers\ImportReaderFactory;
use Datalogix\DataTable\Support\DefinitionResolver;
use Illuminate\Database\Eloquent\Model;

trait InteractsWithImport
{
    protected ?ImportConfiguration $importConfiguration = null;

    /**
     * @param  Closure(ImportConfiguration): mixed|class-string<ImportDefinition>|ImportDefinition|null  $definition
     */
    public function importable(Closure|string|ImportDefinition|null $definition = null): static
    {
        ImportReaderFactory::assertAnySupported();

        $this->importConfiguration = new ImportConfiguration(
            fn (): array => $this->columns(),
            fn (): ?string => isset($this->baseQuery) ? $this->query()->getModel()->getKeyName() : null,
            fn (): ?Model => isset($this->baseQuery) ? $this->query()->getModel() : null,
        );

        match (true) {
            $definition === null => null,
            $definition instanceof Closure => $definition($this->importConfiguration),
            default => DefinitionResolver::resolve($definition, ImportDefinition::class)->configure($this->importConfiguration),
        };

        return $this;
    }

    public function importConfiguration(): ?ImportConfiguration
    {
        return $this->importConfiguration;
    }

    public function isImportable(): bool
    {
        return $this->importConfiguration() !== null;
    }
}
