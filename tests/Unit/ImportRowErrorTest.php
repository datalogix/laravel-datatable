<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportRowError;
use PHPUnit\Framework\TestCase;

class ImportRowErrorTest extends TestCase
{
    public function test_it_exposes_the_constructor_arguments_as_readonly_properties(): void
    {
        $error = new ImportRowError(
            rowNumber: 5,
            rawData: ['Name' => 'Hello world'],
            messages: ['The name field is required.'],
        );

        $this->assertSame(5, $error->rowNumber);
        $this->assertSame(['Name' => 'Hello world'], $error->rawData);
        $this->assertSame(['The name field is required.'], $error->messages);
    }
}
