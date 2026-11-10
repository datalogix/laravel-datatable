<?php

namespace Datalogix\DataTable\Tests\Unit;

use ArgumentCountError;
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
            filename: 'posts-2026-10-20.csv',
            componentName: 'posts-page',
            startedBy: ['guard' => 'web', 'id' => 7],
        );

        $this->assertSame('export-123', $event->exportId);
        $this->assertSame('posts', $event->dataTableKey);
        $this->assertSame('s3', $event->disk);
        $this->assertSame('datatable-exports/export-123.csv', $event->path);
        $this->assertSame('posts-2026-10-20.csv', $event->filename);
        $this->assertSame('posts-page', $event->componentName);
        $this->assertSame(['guard' => 'web', 'id' => 7], $event->startedBy);
    }

    public function test_the_filename_component_and_starter_default_to_null_when_omitted(): void
    {
        $event = new DataTableExportFinished(exportId: 'export-456', dataTableKey: 'posts', disk: 'local', path: 'a.csv');

        $this->assertNull($event->filename);
        $this->assertNull($event->componentName);
        $this->assertNull($event->startedBy);
    }

    public function test_dispatching_with_missing_arguments_throws_instead_of_being_reported(): void
    {
        $this->expectException(ArgumentCountError::class);

        DataTableExportFinished::dispatchSafely(exportId: 'export-789', dataTableKey: 'posts');
    }
}
