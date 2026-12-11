<?php

namespace Datalogix\DataTable\Tests\Unit;

use ArgumentCountError;
use Datalogix\DataTable\Events\DataTableExportFinished;

test('the filename component and starter default to null when omitted', function () {
    $event = new DataTableExportFinished(exportId: 'export-456', dataTableKey: 'posts', disk: 'local', path: 'a.csv');

    expect($event->filename)->toBeNull();
    expect($event->componentName)->toBeNull();
    expect($event->startedBy)->toBeNull();
});

test('dispatching with missing arguments throws instead of being reported', function () {
    $this->expectException(ArgumentCountError::class);

    DataTableExportFinished::dispatchSafely(exportId: 'export-789', dataTableKey: 'posts');
});
