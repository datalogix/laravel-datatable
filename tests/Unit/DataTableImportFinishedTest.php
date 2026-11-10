<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Import\ImportResult;
use PHPUnit\Framework\TestCase;

class DataTableImportFinishedTest extends TestCase
{
    public function test_it_exposes_every_constructor_argument_as_a_matching_public_readonly_property(): void
    {
        $result = new ImportResult(processed: 10, created: 6, updated: 3, errorCount: 1);

        $event = new DataTableImportFinished(
            importId: 'import-123',
            dataTableKey: 'posts',
            result: $result,
            errorReportPath: 'datatable-imports/import-123-errors.csv',
            errorReportDisk: 's3',
            componentName: 'posts-page',
            startedBy: ['guard' => 'web', 'id' => 7],
        );

        $this->assertSame('import-123', $event->importId);
        $this->assertSame('posts', $event->dataTableKey);
        $this->assertSame($result, $event->result);
        $this->assertSame(10, $event->result->processed);
        $this->assertSame('datatable-imports/import-123-errors.csv', $event->errorReportPath);
        $this->assertSame('s3', $event->errorReportDisk);
        $this->assertSame('posts-page', $event->componentName);
        $this->assertSame(['guard' => 'web', 'id' => 7], $event->startedBy);
    }

    public function test_the_error_report_component_and_starter_default_to_null_when_omitted(): void
    {
        $event = new DataTableImportFinished(
            importId: 'import-456',
            dataTableKey: 'posts',
            result: new ImportResult,
        );

        $this->assertNull($event->errorReportPath);
        $this->assertNull($event->errorReportDisk);
        $this->assertNull($event->componentName);
        $this->assertNull($event->startedBy);
    }
}
