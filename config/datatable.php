<?php

return [
    'per_page' => 15,
    // Deduplicated and sorted; the table's per_page is added when missing.
    'per_page_options' => [5, 10, 15, 20, 30, 50, 100],
    'empty_message' => 'No records found.',
    // true/false, or the name of a tk:loading variant.
    'loading' => true,
    'column_toggle' => false,
    'column_draggable' => false,
    'column_resizable' => false,
    'column_pinnable' => false,
    // In pixels; null or 0 removes the ceiling.
    'column_max_min_width' => 400,
    'persist_state' => true,
    // Null: no limit, for each of these three.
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
        'chunk_size' => 500,
        'disk' => 'local',
        'csv' => [
            // Null: by locale (";" where the decimal separator is a comma, "," otherwise).
            'delimiter' => null,
            'bom' => true,
        ],
        'queue' => [
            'connection' => null,
            'name' => null,
            'timeout' => 600,
        ],
        'job_status' => [
            'cache_store' => null,
            'ttl' => 3600,
            // How long the status of a job still waiting in the queue lives.
            'queued_ttl' => 86400,
        ],
    ],
    'import' => [
        'chunk_size' => 200,
        'disk' => 'local',
        'queue' => [
            'connection' => null,
            'name' => null,
            'timeout' => 900,
        ],
        // In kilobytes.
        'max_file_size' => 10240,
        'job_status' => [
            'cache_store' => null,
            'ttl' => 3600,
            // How long the status of a job still waiting in the queue lives (and its upload is kept).
            'queued_ttl' => 86400,
        ],
    ],
];
