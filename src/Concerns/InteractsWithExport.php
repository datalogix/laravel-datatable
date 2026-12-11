<?php

namespace Datalogix\DataTable\Concerns;

use Closure;
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;
use Datalogix\DataTable\Export\Writers\ExportWriterFactory;
use Datalogix\DataTable\Support\DefinitionResolver;

trait InteractsWithExport
{
    protected ?ExportConfiguration $exportConfiguration = null;

    /**
     * @param  Closure(ExportConfiguration): mixed|class-string<ExportDefinition>|ExportDefinition|null  $definition
     */
    public function exportable(Closure|string|ExportDefinition|null $definition = null): static
    {
        ExportWriterFactory::assertAnySupported();

        $this->exportConfiguration = new ExportConfiguration;

        match (true) {
            $definition === null => null,
            $definition instanceof Closure => $definition($this->exportConfiguration),
            default => DefinitionResolver::resolve($definition, ExportDefinition::class)->configure($this->exportConfiguration),
        };

        return $this;
    }

    public function getExportConfiguration(): ?ExportConfiguration
    {
        return $this->exportConfiguration;
    }

    public function isExportable(): bool
    {
        return $this->getExportConfiguration() !== null;
    }

    /**
     * Whether the current user gets the export: the table is exportable and its authorize() callback lets them.
     * What the views check before offering it, so nobody is shown a button that only answers 403.
     */
    public function canExport(): bool
    {
        return $this->isExportable() && $this->getExportConfiguration()->isAuthorized($this);
    }
}
