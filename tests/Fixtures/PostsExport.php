<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;

/**
 * An export defined in a class, with a dependency the container hands to its constructor.
 */
class PostsExport implements ExportDefinition
{
    public function __construct(protected ExportSettings $settings) {}

    public function configure(ExportConfiguration $config): void
    {
        $config->except($this->settings->hiddenColumns)->chunkSize(2);
    }
}
