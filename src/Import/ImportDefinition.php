<?php

namespace Datalogix\DataTable\Import;

/**
 * An import set up in a class of its own, for DataTableBuilder::importable(PostsImport::class): what a closure
 * passed to importable() does, with room to grow, and resolved from the container, so its constructor can
 * ask for what it needs.
 */
interface ImportDefinition
{
    public function configure(ImportConfiguration $config): void;
}
