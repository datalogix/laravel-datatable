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

        // The model straight from the base query: query() would run modifyQueryUsing() every time a field is read.
        $this->importConfiguration = new ImportConfiguration(
            fn (): array => $this->getColumns(),
            fn (): ?string => $this->baseModel()?->getKeyName(),
            fn (): ?Model => $this->baseModel(),
        );

        match (true) {
            $definition === null => null,
            $definition instanceof Closure => $definition($this->importConfiguration),
            default => DefinitionResolver::resolve($definition, ImportDefinition::class)->configure($this->importConfiguration),
        };

        return $this;
    }

    public function getImportConfiguration(): ?ImportConfiguration
    {
        return $this->importConfiguration;
    }

    public function isImportable(): bool
    {
        return $this->getImportConfiguration() !== null;
    }

    /**
     * Whether the current user gets the import: the table is importable and its authorize() callback lets them.
     * What the views check before offering it, so nobody is shown a button that only answers 403.
     */
    public function canImport(): bool
    {
        return $this->isImportable() && $this->getImportConfiguration()->isAuthorized($this);
    }
}
