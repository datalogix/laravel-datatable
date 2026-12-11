<?php

namespace Datalogix\DataTable\Tests\Fixtures;

/**
 * A stand-in for whatever an export class could ask the container for.
 */
class ExportSettings
{
    public function __construct(public array $hiddenColumns = ['slug']) {}
}
