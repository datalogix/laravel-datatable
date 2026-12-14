<?php

/*
|--------------------------------------------------------------------------
| DataTable
|--------------------------------------------------------------------------
|
| Defaults for every table in the app. Most table-level values here are only
| the starting point of a DataTableBuilder: the builder method named next to
| each one overrides it for a single table.
|
| Every key, its default and its per-table method: https://laravel-datatable.datalogix.com.br/docs/configuration.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Pagination and appearance (https://laravel-datatable.datalogix.com.br/docs/tables)
    |--------------------------------------------------------------------------
    */

    // Rows per page of a table that sets none. Per table: ->perPage(25).
    'per_page' => 15,

    // What the footer's "per page" select offers. Deduplicated and sorted, and the table's own per_page is added
    // when missing; [] hides the select. Per table: ->perPageOptions([10, 25, 50]).
    'per_page_options' => [5, 10, 15, 20, 30, 50, 100],

    // Shown when the table has no rows; translated through __(). Per table: ->emptyMessage('No posts yet.').
    'empty_message' => 'No records found.',

    // Shown instead when a search or a filter leaves no rows, above a "Clear filters" button; translated through
    // __(). Per table: ->emptySearchMessage('No posts match.').
    'empty_search_message' => 'No records match the search or filters.',

    // The overlay shown while Livewire loads: true for the default one, false for none, or the name of a
    // tk:loading variant ('spinner'...). Per table: ->loading('spinner').
    'loading' => true,

    // Attributes of tallkit's <tk:table>, under its own (camelCase) names. Per table: ->attributes([...])
    // replaces them all, ->withAttribute('hover', false) changes one.
    'table' => [
        'hover' => true,
        'border' => true,
        'verticalLines' => true,
        'horizontalLines' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Columns (https://laravel-datatable.datalogix.com.br/docs/arranging-columns)
    |--------------------------------------------------------------------------
    |
    | What users can do with the columns in the browser. Their choices are kept
    | in the browser (localStorage), one entry per table. Each is a table-wide
    | default: the builder method of the same name overrides it per table, and
    | a column's own setting wins over both.
    |
    */

    // Show/hide columns from the settings menu and each header. Per table: ->toggleableColumns().
    'toggleable_columns' => false,

    // Reorder columns by dragging the header's handle. Per table: ->draggableColumns().
    'draggable_columns' => false,

    // Resize columns by dragging a header's edge (a double click fits the content). Per table: ->resizableColumns().
    'resizable_columns' => false,

    // Pin columns to the side, so they stay visible while scrolling sideways. Per table: ->pinnableColumns().
    'pinnable_columns' => false,

    // A resizable column can't be made narrower than its content, up to this width in pixels, so a column of
    // long text can still be narrowed. Null or 0 removes the ceiling. Per table: ->columnMinWidthCap(300).
    'column_min_width_cap' => 400,

    /*
    |--------------------------------------------------------------------------
    | Formatting (https://laravel-datatable.datalogix.com.br/docs/column-types)
    |--------------------------------------------------------------------------
    */

    'date' => [
        // PHP date formats for DateColumn ('d/m/Y', 'd/m/Y H:i'...). Null: the app locale's own short format
        // (02/01/2026 in pt_BR, 01/02/2026 in en). Per column: ->format('d M Y').
        'format' => null,
        'datetime_format' => null,

        // Timezone date-times are shown in ('America/Sao_Paulo'...); a date is never shifted. Null: the timezone
        // they come in. Per column: ->timezone('America/Sao_Paulo').
        'timezone' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | State (https://laravel-datatable.datalogix.com.br/docs/state)
    |--------------------------------------------------------------------------
    */

    // Sorts, page, per page, search and filters are always in the URL; this also keeps them in the session, so a
    // visit without them in the URL picks up where the user left. Per table: ->persistState(false).
    'persist_state' => true,

    /*
    |--------------------------------------------------------------------------
    | Limits (https://laravel-datatable.datalogix.com.br/docs/search, https://laravel-datatable.datalogix.com.br/docs/bulk-actions)
    |--------------------------------------------------------------------------
    |
    | Guards against oversized requests. Null removes each limit.
    |
    */

    // Characters kept from a search or a text filter; the rest is cut off.
    'max_search_length' => 255,

    // Rows a bulk action or "Export selected" takes at once; a bigger selection is refused (422), never trimmed.
    // Per table: ->maxSelection(5000).
    'max_selection' => 1000,

    // Hits taken from Laravel Scout for a search, unless the table's Scout query sets its own limit.
    'scout_limit' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Downloads (https://laravel-datatable.datalogix.com.br/docs/export)
    |--------------------------------------------------------------------------
    |
    | The datatable.download route a finished export or an import's error report
    | is downloaded from. Its URL is signed, short-lived and only works for the
    | user (or guest session) that started the job. The route is registered with
    | the app's routes, so `php artisan route:cache` keeps these values.
    |
    */

    'download' => [
        // Domain the route answers on; the URL is then absolute, and that host needs the app's session. Null: any.
        'domain' => null,

        // URL prefix: /datatable/download/{type}/{id}.
        'prefix' => 'datatable',

        // Middleware of the route; "signed:relative" is always added.
        'middleware' => ['web'],

        // How long, in seconds, a download link works.
        'ttl' => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Export (https://laravel-datatable.datalogix.com.br/docs/export, https://laravel-datatable.datalogix.com.br/docs/queues)
    |--------------------------------------------------------------------------
    */

    'export' => [
        // Rows read and written per batch. Per table: ->exportable(fn ($config) => $config->chunkSize(1000)).
        'chunk_size' => 500,

        // Exports of this many rows or more run in a queued job (a queue worker must be running); smaller ones,
        // and "Export selected", run in the request. Null: every export runs in the request. Per table:
        // ->exportable(fn ($config) => $config->async(5000)), or ->async(null).
        'async_threshold' => null,

        // Filesystem disk finished exports are written to, until downloaded; a remote one (s3...) works too. On
        // several servers or workers, use a disk they all share.
        'disk' => 'local',

        'csv' => [
            // Field separator. Null: by locale (";" where the decimal separator is a comma, as in pt_BR, ","
            // otherwise). The export modal still lets the user switch between "," and ";".
            'delimiter' => null,

            // Starts the file with a UTF-8 BOM, so Excel reads the accents right.
            'bom' => true,
        ],

        // Where background exports run (only those that reach ->async($thresholdRows); see https://laravel-datatable.datalogix.com.br/docs/queues).
        'queue' => [
            // Null: the app's default connection, and that connection's default queue.
            'connection' => null,
            'name' => null,

            // The job's timeout, in seconds. Keep the connection's retry_after above it, or a second worker picks
            // the job up while the first still runs (a warning is logged).
            'timeout' => 600,
        ],

        // Progress, result and cancel state of each export, kept in the cache.
        'job_status' => [
            // Null: the app's default cache store. On several servers or workers, use a shared one (not "array").
            'cache_store' => null,

            // Seconds a running or finished export's status lives; datatable:prune-files deletes files older than
            // this that nobody downloaded.
            'ttl' => 3600,

            // Seconds the status of an export still waiting in the queue lives (never less than ttl).
            'queued_ttl' => 86400,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Import (https://laravel-datatable.datalogix.com.br/docs/import, https://laravel-datatable.datalogix.com.br/docs/queues)
    |--------------------------------------------------------------------------
    */

    'import' => [
        // Rows saved per batch. Per table: ->importable(fn ($config) => $config->chunkSize(500)).
        'chunk_size' => 200,

        // Files of this many rows or more are imported in a queued job (a queue worker must be running); smaller
        // ones in the request. Null: every import runs in the request. Per table: ->importable(fn ($config) =>
        // $config->async(5000)), or ->async(null).
        'async_threshold' => null,

        // Filesystem disk uploads and error reports are kept on. On several servers or workers, use a disk they
        // all share.
        'disk' => 'local',

        // The largest file a user can upload, in kilobytes (10240 = 10 MB). PHP's upload_max_filesize and
        // post_max_size must allow it too.
        'max_file_size' => 10240,

        // Where background imports run (only those that reach ->async($thresholdRows); see https://laravel-datatable.datalogix.com.br/docs/queues).
        'queue' => [
            // Null: the app's default connection, and that connection's default queue.
            'connection' => null,
            'name' => null,

            // The job's timeout, in seconds. Keep the connection's retry_after above it, or a second worker picks
            // the job up while the first still runs (a warning is logged).
            'timeout' => 900,
        ],

        // Progress, result and cancel state of each import, kept in the cache.
        'job_status' => [
            // Null: the app's default cache store. On several servers or workers, use a shared one (not "array").
            'cache_store' => null,

            // Seconds a running or finished import's status lives; datatable:prune-files deletes uploads and error
            // reports older than this.
            'ttl' => 3600,

            // Seconds the status of an import still waiting in the queue lives, and its upload is kept (never less
            // than ttl).
            'queued_ttl' => 86400,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | File cleanup (https://laravel-datatable.datalogix.com.br/docs/queues)
    |--------------------------------------------------------------------------
    */

    'prune_files' => [
        // Runs `php artisan datatable:prune-files` hourly through the app's scheduler. Turn off to schedule it
        // yourself.
        'schedule' => true,
    ],

];
