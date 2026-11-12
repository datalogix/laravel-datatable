<?php

return [
    // Rows per page of a table that sets none.
    'per_page' => 15,
    // Deduplicated and sorted; the table's per_page is added when missing.
    'per_page_options' => [5, 10, 15, 20, 30, 50, 100],
    // Shown when there are no rows; translated through __().
    'empty_message' => 'No records found.',
    // true/false, or the name of a tk:loading variant.
    'loading' => true,
    // Defaults of the builder methods of the same name: show/hide columns from the settings menu, drag to reorder,
    // resize, pin.
    'column_toggle' => false,
    'column_draggable' => false,
    'column_resizable' => false,
    'column_pinnable' => false,
    // In pixels; null or 0 removes the ceiling.
    'column_max_min_width' => 400,
    // Also keeps sorts, page, per page, search and filters in the session.
    'persist_state' => true,
    // Characters a search keeps, rows selected at once, Scout hits a search takes. Null: no limit, for each.
    'max_search_length' => 255,
    'max_selection' => 1000,
    'scout_limit' => 1000,
    'date' => [
        // Null: the app locale's own short format (02/01/2026 in pt_BR, 01/02/2026 in en).
        'format' => null,
        'datetime_format' => null,
        // Null: date-times are shown in the timezone they come in.
        'timezone' => null,
    ],
    'number' => [
        // Null: the app locale's own (1.234,5 in pt_BR, 1,234.5 in en); "." and "," without the intl extension.
        'decimal_separator' => null,
        'thousands_separator' => null,
    ],
    // Attributes of tallkit's <tk:table>, under its own (camelCase) names.
    'table' => [
        'hover' => true,
        'border' => true,
        'verticalLines' => true,
        'horizontalLines' => true,
    ],
    'prune_files' => [
        // Runs datatable:prune-files hourly through the app's scheduler; turn off to schedule it yourself.
        'schedule' => true,
    ],
    // The signed route a finished export or an import's error report is downloaded from: its URL prefix, its
    // middleware ("signed:relative" is added) and how long, in seconds, a link works.
    'download' => [
        // Null: any domain.
        'domain' => null,
        'prefix' => 'datatable',
        'middleware' => ['web'],
        'ttl' => 300,
    ],
    'export' => [
        // Rows read and written per batch.
        'chunk_size' => 500,
        // Where finished exports are written.
        'disk' => 'local',
        'csv' => [
            // Null: by locale (";" where the decimal separator is a comma, "," otherwise).
            'delimiter' => null,
            // A UTF-8 BOM, so Excel reads the accents right.
            'bom' => true,
        ],
        'queue' => [
            // Null: the app's default connection, and that connection's default queue.
            'connection' => null,
            'name' => null,
            // In seconds.
            'timeout' => 600,
        ],
        'job_status' => [
            // Null: the app's default cache store.
            'cache_store' => null,
            // In seconds, like queued_ttl: how long a running or finished job's status lives.
            'ttl' => 3600,
            // How long the status of a job still waiting in the queue lives.
            'queued_ttl' => 86400,
        ],
    ],
    'import' => [
        // Rows saved per batch.
        'chunk_size' => 200,
        // Where uploads and error reports are kept.
        'disk' => 'local',
        'queue' => [
            // Null: the app's default connection, and that connection's default queue.
            'connection' => null,
            'name' => null,
            // In seconds.
            'timeout' => 900,
        ],
        // In kilobytes.
        'max_file_size' => 10240,
        'job_status' => [
            // Null: the app's default cache store.
            'cache_store' => null,
            // In seconds, like queued_ttl: how long a running or finished job's status lives.
            'ttl' => 3600,
            // How long the status of a job still waiting in the queue lives (and its upload is kept).
            'queued_ttl' => 86400,
        ],
    ],
];
