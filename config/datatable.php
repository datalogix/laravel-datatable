<?php

return [
    'per_page' => 15,
    'per_page_options' => [5, 10, 15, 20, 30, 50, 100],
    'empty_message' => 'No records found.',
    'loading' => true,
    'column_toggle' => false,
    'column_draggable' => false,
    'column_resizable' => false,
    'column_pinnable' => false,
    'column_max_min_width' => 400,
    'persist_state' => true,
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
    'export' => [
        'chunk_size' => 500,
        'disk' => 'local',
        'csv' => [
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
        'max_file_size' => 10240,
        'job_status' => [
            'cache_store' => null,
            'ttl' => 3600,
        ],
    ],
];
