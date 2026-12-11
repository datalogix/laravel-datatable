# Export

Users download the table's rows as CSV or XLSX, with the columns and the separator they pick.

## Example

The export button in the settings menu downloads the rows as CSV or XLSX, with the columns and the separator picked in its modal.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable(),
            BadgeColumn::make('status'),
            NumberColumn::make('views'),
            DateColumn::make('published_at', label: 'Published'),
        )
        ->exportable()
        ->perPage(5);
}
```

## Requirements

Export and import read and write files through optional packages. Install at least one:

- [`league/csv`](https://github.com/thephpleague/csv) 9.29.1+ for CSV;
- [`openspout/openspout`](https://github.com/openspout/openspout) 4.19+ or 5.x for XLSX (5 needs PHP 8.3+, 5.4+ needs PHP 8.4).

The formats offered are the ones whose package is installed. An import also needs `league/csv` for its error report, so an XLSX import needs both. `exportable()` or `importable()` without any of them fails with a message naming the package to install.

## Setting it up

`exportable()` adds an "Export" item to the table's settings menu, and `importable()` an "Import" item. Called with no argument, every column is exported, and every column can be imported into:

```php
$builder->exportable()->importable();
```

To change that, give either one a closure. It gets the export or import configuration (the `$config` the rest of this page talks about), to set up with the methods below:

```php
$builder
    ->exportable(fn ($config) => $config->except(['internal_notes']))
    ->importable(fn ($config) => $config
        ->field('title', fn ($field) => $field->required())
        ->upsert(uniqueBy: ['slug']));
```

### Export options

| Method | What it does |
| --- | --- |
| `only(['title', 'status'])` | Exports only these columns, by name |
| `except(['internal_notes'])` | Exports every column but these |
| `chunkSize(1000)` | Rows read and written at a time (config: `export.chunk_size`, 500) |
| `async(5000)` | Sends exports of that many rows or more to the queue (see [In the request or on a queue](#in-the-request-or-on-a-queue)) |
| `authorize(fn ...)` | Who may export (see [Who can export and import](#who-can-export-and-import)) |
| `withMountState(['team'])` | The component properties a queued job needs (see [Component properties in a queued job](#component-properties-in-a-queued-job)) |

What `importable()` takes is in [Import](import.md#setting-it-up).

### Definition classes

Instead of a closure, `exportable()` and `importable()` take a class of its own: handy once the setup grows, or to share it between tables. Give its name, and it's made through the container, so the constructor can ask for dependencies; or give an instance.

```php
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;
use Illuminate\Contracts\Config\Repository;

class PostsExport implements ExportDefinition
{
    public function __construct(protected Repository $config) {} // or any other dependency

    public function configure(ExportConfiguration $config): void
    {
        $config->except(['internal_notes'])->async(5000);
    }
}
```

```php
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportDefinition;

class PostsImport implements ImportDefinition
{
    public function configure(ImportConfiguration $config): void
    {
        $config->field('title', fn ($field) => $field->required())->upsert(uniqueBy: ['slug']);
    }
}
```

```php
$builder->exportable(PostsExport::class)->importable(PostsImport::class);
```

A class that doesn't implement `ExportDefinition` or `ImportDefinition` throws.

### Who can export and import

By default, everyone who sees the table can export and import. `authorize()` limits it: the closure gets the builder and returns whether the current user may.

```php
use Datalogix\DataTable\DataTableBuilder;

$builder->importable(fn ($config) => $config
    ->authorize(fn (DataTableBuilder $builder) => auth()->user()->can('import', Post::class)));
```

A user it refuses doesn't see the menu item, and is refused (403) if they call the export or import some other way. `$builder->canExport()` and `$builder->canImport()` tell whether the current user gets them. A queued job checks it again as it starts, as the user who started it.

### In the request or on a queue

Exports and imports run right away, in the request, by default. For big ones, give a threshold with `async($thresholdRows)`, or `async_threshold` in the config for every table: an export of that many rows or more, or an import of a file with that many rows or more, then goes to a queued job, and a smaller one still runs at once. `async(null)` keeps one table in the request whatever the config says. What a queued job needs is in [Queues](queues.md).

### Component properties in a queued job

A queued job can't take the Livewire component along: it makes the component again and builds the table from it. Properties set by the page (a filter of yours, the `$team` a route gave) are lost on the way, unless listed with `withMountState()`:

```php
$builder
    ->for(Post::query()->whereBelongsTo($this->team))
    ->exportable(fn ($config) => $config->async(5000)->withMountState(['team']));
```

The job gets those public properties back before it builds the table. None are listed by default, so a table whose query depends on one needs it listed.

## Exporting

The export modal lets the user pick:

- the format, CSV or XLSX, among those installed;
- the columns, in the order the user dragged them to: the ones they see start ticked, the ones they hid are listed unticked after them; at least one is needed;
- for CSV, the separator (see [CSV](#csv)).

The file has a header row with each column's label, translated, then one row per record:

- the rows come out in the order the table shows them, its current sort, search and filters included;
- each value is the column's export value: the plain value, not its markup. An enum is written as its value, a date-time as `Y-m-d H:i:s` (a `DateColumn` writes a plain date as `Y-m-d`), a list joined by commas, `true`/`false` as `1`/`0`. A column's `->exportUsing()` changes it (see [Columns](../columns/columns.md));
- the file is named after the table and the time: `posts-2026-12-11-103000.csv`.

### Export selected

With an exportable table that has bulk actions, the bulk bar shows "Export selected": it opens the same modal for the selected rows only, still in the table's order. It always runs in the request, since a selection is at most `max_selection` rows.

## File formats

### CSV

CSV files are written the way Excel expects them:

- with a UTF-8 BOM, so accents show right;
- separated by `;` where the app's locale uses a decimal comma, like `pt_BR` (`,` otherwise).

Set `export.csv.delimiter`/`export.csv.bom` in the config to choose. The export modal also lets the user pick the separator for their own Excel (`,` or `;`), starting at that default: Excel follows the language of the user's system, which the app's locale may not match.

How an import reads CSV and XLSX files is in [Import](import.md#file-formats).

### XLSX

An XLSX export:

- writes every text as text, so a value like `=HYPERLINK(...)` never runs as a formula;
- cuts a cell longer than Excel holds (32,767 characters) instead of failing;
- goes on in a new sheet, header included, past Excel's 1,048,576 rows.

### Numbers and dates

Numbers export as numbers, except a code with a leading zero (`007`, a zip code) or a number longer than the 15 digits a spreadsheet holds (an 18-digit id), which stay text. A CSV separated by `;` writes them with a decimal comma, as the Excel that expects `;` reads them. A number column of an import takes a decimal comma back: `1,500` is read as 1.5 only where the locale uses a decimal comma.

A date-time exported in `date.timezone` (or the column's `->timezone()`) is read back in it on import, so a round trip never shifts it; a `castUsing()` on the field replaces that.

## Downloads

Export and import files may live on any disk (`'disk'` under `export`/`import` in the config), a remote one like S3 included.

Every export, in the request or in the background, "Export selected" included, is written to that disk, and the browser then goes to a short-lived signed URL (`download.ttl`, 300 seconds) that streams it and deletes it once sent; an error report too. A download that fails on the way can be tried again (one the client drops is only noticed where the server doesn't buffer the response).

The URL:

- is relative, so a scheme forced for generated URLs behind a proxy doesn't break its signature;
- keeps the app's subdirectory when it is served from one;
- only works for whoever started the job: the same user, or the same session for a guest.

The route is named `datatable.download` (`DataTableDownloadController::url($type, $id)` signs one), with its domain (`download.domain`, any by default), prefix and middleware under `download` in the config. It is registered with the app's routes, so `php artisan route:cache` keeps it with the config it was cached with.

### Downloads on another domain

With a `download.domain`:

- the URL is absolute, on that domain, and its signature still covers only its path and query;
- the download is then a request to another host, which recognizes its user only through the session cookie;
- that host needs the app's session (a `SESSION_DOMAIN` such as `.example.com` that covers both hosts, and the same session store), or a logged-in user is a stranger there and a guest's session another one, and the download is refused.

## Events

When an export or import is done, an event is dispatched, for your own listeners to act on (mail the file, log the import...):

- `DataTableExportFinished`, with `exportId`, `dataTableKey`, `disk`, `path`, `filename` (the name the user downloads it under);
- `DataTableImportFinished`, with `importId`, `dataTableKey`, `result` (an `ImportResult` with `processed`, `created`, `updated`, `errorCount`, `rolledBack`) and `errorReportPath`/`errorReportDisk`, where the error report was written.

Both also carry:

- `componentName`, the Livewire component, since two components can each have a `table()`;
- `startedBy`, `['guard' => 'web', 'id' => 7]`, or `null` for a guest.

```php
use Datalogix\DataTable\Events\DataTableImportFinished;
use Illuminate\Support\Facades\Event;

Event::listen(function (DataTableImportFinished $event) {
    if ($event->result->errorCount > 0) {
        logger()->warning("Import {$event->importId} had {$event->result->errorCount} failing rows.");
    }
});
```

A listener that throws is reported and doesn't fail the export or import.

An export that runs in the request (without `async()`, below its threshold, or "Export selected") dispatches the event inside the user's request, so a slow listener (sending mail, uploading the file) delays the download: make it a `ShouldQueue` listener. A queued listener has no logged-in user; look the user up from `startedBy`.

An editable cell has its own event, `DataTableCellUpdated` (see [Editable cells](../columns/editable-cells.md#how-a-change-is-saved)).
