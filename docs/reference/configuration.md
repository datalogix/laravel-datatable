# Configuration

Every key of `config/datatable.php`, its default, and the builder method that overrides it for one table.

## How the config works

The package works without a config file of yours: each key below has a default. To change one, publish the file and edit it:

```bash
php artisan vendor:publish --tag=datatable-config   # config/datatable.php
```

A key you leave out of your copy keeps its default, so the file can hold only what you change:

```php
// config/datatable.php
return [
    'per_page' => 25,
    'persist_state' => false,
];
```

Most table-level values are only the starting point of each `DataTableBuilder`: the method in the "Per table" column overrides them for one table, and [`DataTableBuilder::configureUsing()`](../tables/tables.md#defaults-for-every-table) sets defaults in code instead. `null` means the default the "Meaning" column gives; for the limits, no limit.

## Pagination and appearance

| Key | Default | Meaning | Per table |
| --- | --- | --- | --- |
| `per_page` | `15` | Rows per page | `->perPage(25)` |
| `per_page_options` | `[5, 10, 15, 20, 30, 50, 100]` | What the footer's "per page" select offers: deduplicated, sorted, the table's `per_page` added when missing; `[]` hides it | `->perPageOptions([...])` |
| `empty_message` | `'No records found.'` | Shown when there are no rows, translated through `__()` | `->emptyMessage('...')` |
| `empty_search_message` | `'No records match the search or filters.'` | Shown instead when a search or a filter leaves no rows, above a "Clear filters" button | `->emptySearchMessage('...')` |
| `loading` | `true` | The loading overlay: `true`, `false` for none, or a `tk:loading` variant name | `->loading('spinner')` |
| `table` | `hover`, `border`, `verticalLines`, `horizontalLines` all `true` | Attributes of tallkit's `<tk:table>`, under its camelCase names | `->attributes([...])`, `->withAttribute('hover', false)`; `->dense()`, `->striped()`, `->stickyHeader()` add `dense`, `striped` and `sticky` |

See [Tables](../tables/tables.md).

## Columns

What users can do with the columns in the browser; their choices are kept in `localStorage`, per table. A column's own setting wins over the table's, which wins over the config.

| Key | Default | Meaning | Per table |
| --- | --- | --- | --- |
| `toggleable_columns` | `false` | Show/hide columns from the settings menu and each header | `->toggleableColumns()` |
| `draggable_columns` | `false` | Reorder columns by dragging the header's handle | `->draggableColumns()` |
| `resizable_columns` | `false` | Resize columns by dragging a header's edge | `->resizableColumns()` |
| `pinnable_columns` | `false` | Pin columns to the side while scrolling sideways | `->pinnableColumns()` |
| `column_min_width_cap` | `400` | The most a resizable column's minimum width can be, in pixels; `null` or `0` removes the ceiling | `->columnMinWidthCap(300)` |

See [Arranging columns](../columns/arranging-columns.md).

## Formatting

| Key | Default | Meaning | Per column |
| --- | --- | --- | --- |
| `date.format` | `null` | PHP date format of `DateColumn` dates; `null`: the app locale's short format (`02/01/2026` in pt_BR) | `->format('d M Y')` |
| `date.datetime_format` | `null` | The same, for date-times | `->format(...)` |
| `date.timezone` | `null` | Timezone date-times are shown in (a date is never shifted); `null`: the one they come in | `->timezone('America/Sao_Paulo')` |

The separators of numbers are tallkit's: `number.decimal_separator` and `number.thousands_separator` in `config/tallkit.php`. See [`NumberColumn`](../columns/column-types.md#numbercolumn).

## State and limits

| Key | Default | Meaning | Per table |
| --- | --- | --- | --- |
| `persist_state` | `true` | Also keeps sorts, page, per page, search and filters in the session, not only in the URL | `->persistState(false)` |
| `max_search_length` | `255` | Characters kept from a search or a text filter | — |
| `max_selection` | `1000` | Rows a bulk action or "Export selected" takes at once; a bigger selection is refused (422) | `->maxSelection(5000)` |
| `scout_limit` | `1000` | Hits taken from Laravel Scout, unless the Scout query sets its own limit | — |

See [State](../tables/state.md), [Search](../filters-and-search/search.md) and [Bulk actions](../actions/bulk-actions.md).

## Downloads

The signed `datatable.download` route finished exports and import error reports are downloaded from. It is registered with the app's routes, so `php artisan route:cache` keeps these values.

| Key | Default | Meaning |
| --- | --- | --- |
| `download.domain` | `null` | Domain the route answers on (the URL is then absolute, and that host needs the app's session); `null`: any |
| `download.prefix` | `'datatable'` | URL prefix: `/datatable/download/{type}/{id}` |
| `download.middleware` | `['web']` | The route's middleware; `signed:relative` is always added |
| `download.ttl` | `300` | Seconds a download link works |

See [Downloads](../export-and-import/export.md#downloads).

## Export and import

The same keys exist under `export` and `import`, except where noted.

| Key | Default | Meaning |
| --- | --- | --- |
| `export.chunk_size` / `import.chunk_size` | `500` / `200` | Rows read and written, or saved, per batch; per table with `$config->chunkSize(...)` |
| `export.async_threshold` / `import.async_threshold` | `null` | An export of this many rows or more, or an import of a file that big, runs in a queued job (a queue worker must be running), a smaller one in the request; `null`: always in the request. Per table with `$config->async(...)` |
| `export.disk` / `import.disk` | `'local'` | Filesystem disk of exports, or of uploads and error reports; shared by every server and worker when there are several |
| `export.csv.delimiter` | `null` | CSV separator; `null`: `;` where the locale uses a decimal comma, `,` otherwise |
| `export.csv.bom` | `true` | Starts CSV files with a UTF-8 BOM, so Excel reads accents right |
| `import.max_file_size` | `10240` | Largest upload, in kilobytes, stated under the upload field; PHP's `upload_max_filesize` and `post_max_size`, and tallkit's `upload.max_size` for CSV and XLSX (20480 by default), must allow it too |
| `*.queue.connection` / `*.queue.name` | `null` | Connection and queue of background jobs; `null`: the app's default connection and its default queue |
| `*.queue.timeout` | `600` / `900` | Job timeout, in seconds; the connection's `retry_after` must be longer |
| `*.job_status.cache_store` | `null` | Cache store of each job's progress, result and cancel state; `null`: the default one (a shared one with several servers, never `array`) |
| `*.job_status.ttl` | `3600` | Seconds a running or finished job's status lives; files older than this are pruned |
| `*.job_status.queued_ttl` | `86400` | Seconds the status of a job still waiting in the queue (and an import's upload) lives; never less than `ttl` |

See [Export](../export-and-import/export.md), [Import](../export-and-import/import.md) and [Queues](../export-and-import/queues.md).

## File cleanup

| Key | Default | Meaning |
| --- | --- | --- |
| `prune_files.schedule` | `true` | Runs `php artisan datatable:prune-files` hourly through the app's scheduler; `false` to schedule it yourself |

See [Queues](../export-and-import/queues.md#cleaning-up-files).
