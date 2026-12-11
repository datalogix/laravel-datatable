<?php

namespace Datalogix\DataTable\Tests\Fixtures;

use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportDefinition;

class PostsImport implements ImportDefinition
{
    public function configure(ImportConfiguration $config): void
    {
        $config
            ->field('title', fn ($field) => $field->required()->label('Título'))
            ->upsert(uniqueBy: ['slug']);
    }
}
