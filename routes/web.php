<?php

use Datalogix\DataTable\Http\DataTableDownloadController;
use Illuminate\Support\Facades\Route;

Route::middleware([...(array) config('datatable.download.middleware', ['web']), 'signed:relative'])
    ->domain(config('datatable.download.domain'))
    ->get(trim((string) config('datatable.download.prefix', 'datatable'), '/').'/download/{type}/{id}', DataTableDownloadController::class)
    ->whereIn('type', ['export', 'import'])
    ->name('datatable.download');
