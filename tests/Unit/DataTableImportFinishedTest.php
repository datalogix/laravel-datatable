<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Events\DataTableImportFinished;
use Datalogix\DataTable\Import\ImportResult;

test('the error report component and starter default to null when omitted', function () {
    $event = new DataTableImportFinished(
        importId: 'import-456',
        dataTableKey: 'posts',
        result: new ImportResult,
    );

    expect($event->errorReportPath)->toBeNull();
    expect($event->errorReportDisk)->toBeNull();
    expect($event->componentName)->toBeNull();
    expect($event->startedBy)->toBeNull();
});
