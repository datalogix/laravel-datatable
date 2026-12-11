<?php

namespace Datalogix\DataTable\Export;

/**
 * An export set up in a class of its own, for DataTableBuilder::exportable(PostsExport::class): what a closure
 * passed to exportable() does, with room to grow, and resolved from the container, so its constructor can
 * ask for what it needs.
 */
interface ExportDefinition
{
    public function configure(ExportConfiguration $config): void;
}
