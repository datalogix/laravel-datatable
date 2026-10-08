<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Events\DataTableExportFinished;
use PHPUnit\Framework\TestCase;

class DataTableExportFinishedTest extends TestCase
{
    public function test_it_exposes_every_constructor_argument_as_a_matching_public_readonly_property(): void
    {
        $event = new DataTableExportFinished(
            exportId: 'export-123',
            dataTableKey: 'posts',
            disk: 's3',
            path: 'datatable-exports/export-123.csv',
        );

        $this->assertSame('export-123', $event->exportId);
        $this->assertSame('posts', $event->dataTableKey);
        $this->assertSame('s3', $event->disk);
        $this->assertSame('datatable-exports/export-123.csv', $event->path);
    }
}
