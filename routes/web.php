<?php

use Datalogix\DataTable\Http\DataTableDownloadController;
use Illuminate\Support\Facades\Route;

// Signed and short-lived, for whoever started the job (see DataTableDownloadController). Skipped once the app's
// routes are cached: `php artisan route:cache` keeps it, with the download.* config it was cached with.
Route::middleware([...(array) config('datatable.download.middleware', ['web']), 'signed:relative'])
    ->domain(config('datatable.download.domain'))
    ->get(trim((string) config('datatable.download.prefix', 'datatable'), '/').'/download/{type}/{id}', DataTableDownloadController::class)
    ->whereIn('type', ['export', 'import'])
    ->name('datatable.download');
