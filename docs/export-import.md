# Export and import

Requires [`league/csv`](https://github.com/thephpleague/csv) 9.27+ and/or [`openspout/openspout`](https://github.com/openspout/openspout) 4.19+ or 5.x (5 needs PHP 8.3+, 5.4+ needs PHP 8.4; install at least one; XLSX import also needs `league/csv` for its error report).

## Setting it up

```php
use Illuminate\Support\Carbon;

$builder
    ->exportable(fn ($config) => $config->except(['secret_column']))   // all columns exportable by default
    ->importable(fn ($config) => $config
        ->field('title', fn ($field) => $field->required())      // customize a column-derived field
        ->field('published_at', fn ($field) => $field->castUsing(fn ($value) => Carbon::parse($value)))
        ->except(['secret_column'])                               // or ->only([...]) to restrict
        ->upsert(uniqueBy: ['slug'])
        ->fillUsing(fn (array $row) => [...$row, 'team_id' => auth()->user()->team_id]));
```

Instead of a closure, `exportable()` and `importable()` take a class of its own — handy once the setup grows, or to share it between tables. Give its name (it's made through the container, so the constructor can ask for dependencies) or an instance:

```php
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;

class PostsExport implements ExportDefinition
{
    public function __construct(protected Repository $config) {} // Illuminate\Contracts\Config\Repository, or any other dependency

    public function configure(ExportConfiguration $config): void
    {
        $config->except(['secret_column'])->async(5000);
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

Export and import are offered only to the users their `->authorize(fn (DataTableBuilder $builder) => ...)` lets through (`$builder->canExport()`/`canImport()`). On the export or import configuration (the `$config` of `exportable()`/`importable()`), `->chunkSize(500)` sets how many rows are read or written at a time, and `->withMountState(['team'])` the public component properties a queued job gets back before it builds the table (none by default: a table whose query depends on one, like `$this->team`, needs it listed).

Exports and imports run right away, in the request, unless `$config->async($thresholdRows)` sends the big ones to the queue (see [Queues](queues.md)).

## Exporting

Exported rows come out in the order the table shows them, its current sort included, the selected rows of "Export selected" too. The export modal starts with the columns the user sees ticked, in the order they dragged them to; columns they hid are listed unticked, after those. "Export selected" always runs in the request: a selection is at most `max_selection` rows.

## Importing

Every column declared with `->column()` becomes a mappable import field by default (same label, optional) — except the model's primary key, which is never offered — so users can match uploaded file columns against them without any extra setup. `->upsert(uniqueBy: ['slug'], updateColumns: ['title'])` updates only those columns of an existing record (all of the row's by default); `upsert(uniqueBy: [])` throws. Use `->field()` to mark a field required, add validation `->rules()`, or cast the raw value; use `->only()`/`->except()` to restrict which columns are offered, or `->field()` to register a field that has no matching column at all. When mapping columns, the UI pre-fills each file header against a field with a matching name or label (case/spacing-insensitive), so the user usually only has to fix mismatches instead of mapping everything by hand.

Before an import runs, the column mapping is checked: at least one file column has to be matched, every `required()` field and upsert key (but the primary key) needs one, and no field can take two of them — the error shows under the selects, which mark the required fields.

A column read through a relation (`author.name`, a `RelationColumn`), or with any other dotted name (a JSON `meta.color`, a joined `users.email`), is not offered on its own: saving a row only writes the model's own attributes by their plain name, so its value would be dropped or fail the save. To import one, declare it with `->field()` and turn it into attributes in `->fillUsing()`:

```php
use App\Models\Author;
use Illuminate\Support\Arr;

->importable(fn ($config) => $config
    ->field('author.name')
    ->fillUsing(fn (array $row) => [
        ...Arr::except($row, 'author.name'),
        'author_id' => Author::firstOrCreate(['name' => $row['author.name']])->id,
    ]))
```

### Upserts

Upserting by the primary key — `->upsert(uniqueBy: ['id'])` — makes the round trip work: export the table, edit the file in a spreadsheet, import it back, and each row updates the record it came from. The `id` column is then offered for mapping; a row with an empty `id` is a new record, and an `id` the table doesn't list is a row error, never a record created with that key. With `fast: true`, each chunk is written in a single `upsert` statement (falling back to one row at a time when the database refuses the batch, so a bad row still only fails itself, and is reported once). An integer key matches the way the database compares it, so `007` updates record 7 on both paths. It writes what the model would — `$fillable`/`$guarded`, casts and mutators apply, and what `fillUsing()` adds is kept — but fires no model events. Upsert keys are looked up and written as the model stores them (a lowercasing mutator on `email` included), on both paths. An expression index (`lower(email)`) can't back the keys; on MySQL, a table with one makes a fast upsert go one row at a time. A row with a blank key is always a new record. A row that shares the value of another unique index with a record of another key goes through one at a time, so it can't update that record; a partial unique index (Postgres, SQLite) can't back a fast upsert.

An upsert only ever updates records the table itself lists: matches are looked up through the builder's query (`for()`/`modifyQueryUsing()` included), and a row whose key matches a record outside of it is reported as a row error instead of overwriting it. New records are written through the model, though, so the table's query constraints don't carry over to them: use `->fillUsing()` to add scope attributes such as `team_id` to every row. Attributes it adds are set even when they aren't in the model's `$fillable`, since they come from your code, not from the uploaded file. A value it changes in a field of the file is filled like the file's own (a `trim()` doesn't open a guarded column): to force a column the file could also bring, leave it out of the fields (`->except(['team_id'])`) and add it in `fillUsing()`.

### Transactions

An import commits one chunk at a time (`chunk_size`, 200 rows by default), with every row in a savepoint of its own: a row that fails is reported and undone alone, the rest of its chunk still goes in. For all or nothing instead, make it atomic — if any row fails, nothing is imported, and the error report still lists every failing row. An atomic import runs in a single transaction, so it shows no progress until it is done (a status written from inside it would stay uncommitted in a cache kept in the database), and only sees a cancel the database lets it read:

```php
->importable(fn ($config) => $config->atomic())
```

Since rows are written inside a transaction, anything a model observer or event sends out (a job, a mail...) should wait for the commit — `ShouldQueueAfterCommit`, `afterCommit()` — or it may go out for a row that is then rolled back.

### The error report

The error report of an import says which rows failed and why. A row the database refused says only that (the database's own message, with its SQL and other rows' values, goes to the log, once per import). An empty CSV header cell at the end of the line (`name;email;;`, as Excel saves it) is ignored, blank lines are skipped (the report still names each row by its row in the file — a quoted value spanning several lines is one row — or `Sheet2!5` on a following sheet of an XLSX file), and the apostrophe an export put in front of a formula-like value (`'=SUM(A1)`) is taken off again when the file is imported back — only that one: `'-5` stays as it is. A value that already started with that apostrophe (`'=x` typed into a cell) can't be told apart, and comes back without it. An uploaded file of the wrong type or bigger than `import.max_file_size` (in kilobytes, 10240 by default) is refused under the file field, and a file is imported only after it was prepared (its header read) for that table. While a table's import is still running, a new file for that table is refused under the file field; one that finished, failed or was cancelled makes way for it.

## File formats

CSV files are written the way Excel expects them: with a UTF-8 BOM (so accents show right) and separated by `;` where the app's locale uses a decimal comma, like `pt_BR` (`,` otherwise). Set `export.csv.delimiter`/`export.csv.bom` in the config to choose. The export modal also lets the user pick the separator for their own Excel (`,` or `;`), starting at that default: Excel follows the language of the user's system, which the app's locale may not match. Imported CSV files may use `,`, `;`, tab or `|` (detected from the header line, the first one that isn't blank), in UTF-8 or Windows-1252 — the "CSV" an older Excel saves.

Date and time cells of an XLSX file come in as `Y-m-d`/`Y-m-d H:i:s` strings, the same as a CSV has (the file doesn't say whether a cell is a date or a date-time, so a date-time at exactly midnight comes in as `Y-m-d`; a `date` rule or cast takes both); an XLSX file is read sheet after sheet as long as each one starts with the same header (as a big export writes it). Every cell of an XLSX import comes in as text, like a CSV's, so a rule like `string` or `digits` sees the same value from both. A date-time exported in `date.timezone` (or the column's `->timezone()`) is read back in it on import, so a round trip never shifts it; a `castUsing()` on the field replaces that.

Numbers export as numbers, except a code with a leading zero (`007`, a zip code) or a number longer than the 15 digits a spreadsheet holds (an 18-digit id), which stay text; a CSV separated by `;` writes them with a decimal comma, as the Excel that expects `;` reads them, and a number column of an import takes a decimal comma back (`1,500` is read as 1.5 only where the locale uses a decimal comma).

An XLSX export writes every text as text, so a value like `=HYPERLINK(...)` never runs as a formula, cuts a cell longer than Excel holds (32,767 characters) instead of failing, and goes on in a new sheet, header included, past Excel's 1,048,576 rows.

## Downloads

Export and import files may live on any disk (`'disk'` under `export`/`import` in the config), a remote one like S3 included. Every export — in the request or in the background, "Export selected" included — is written to that disk, and the browser then goes to a short-lived signed URL (`download.ttl`, 300 seconds) that streams it and deletes it once sent; an error report too. A download that fails on the way can be tried again (one the client drops is only noticed where the server doesn't buffer the response). The URL is relative (so a scheme forced for generated URLs behind a proxy doesn't break its signature), keeps the app's subdirectory when it is served from one, and only works for whoever started the job: the same user, or the same session for a guest.

The route is named `datatable.download` (`DataTableDownloadController::url($type, $id)` signs one), with its domain (`download.domain`, any by default), prefix and middleware under `download` in the config; it is registered with the app's routes, so `php artisan route:cache` keeps it with the config it was cached with. With a `download.domain` the URL is absolute, on that domain, and its signature still covers only its path and query. The download is then a request to another host, which recognizes its user only through the session cookie: that host needs the app's session (a `SESSION_DOMAIN` such as `.example.com` that covers both hosts, and the same session store), or a logged-in user is a stranger there and a guest's session another one, and the download is refused.

## Events

When a job is done, a `DataTableExportFinished` (`exportId`, `dataTableKey`, `disk`, `path`, `filename` — the name the user downloads it under) or `DataTableImportFinished` (`importId`, `dataTableKey`, `result` — an `ImportResult` with `processed`, `created`, `updated`, `errorCount`, `rolledBack` — and `errorReportPath`/`errorReportDisk`, where the error report was written) event is dispatched. Both also carry `componentName` (the Livewire component, since two components can each have a `table()`) and `startedBy` (`['guard' => 'web', 'id' => 7]`, or `null` for a guest). A listener that throws is reported and doesn't fail the export or import.

Without `async()` the event is dispatched inside the user's request, so a slow listener (sending mail, uploading the file) delays the download: make it a `ShouldQueue` listener. A queued listener has no logged-in user; look the user up from `startedBy`.
