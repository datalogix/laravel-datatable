# Changelog

All notable changes to this package are documented in this file.

## [0.1.0] - 2026-10-08

First release.

### Tables

- `DataTableBuilder` declared as a method of a Livewire component (plain or `#[Computed]`, with a `DataTableBuilder` return type) and rendered with `<x-datatable>`; several tables per component, each with its own state.
- A table method must take no required arguments: a key naming one (`tableFor(string $type)`) is refused like any other method that isn't a table, instead of an `ArgumentCountError`.
- Built on the `tk:` components of [datalogix/tallkit](https://github.com/datalogix/tallkit) ^0.2; requires Laravel 12 or 13 and Livewire ^4.4.8 (earlier 4.x releases have known XSS and authorization-bypass advisories).
- State (sorts, page, per-page, search, filters) kept in the URL and, by default, in the session (`persist_state`); a "Clear filters" button puts it back to the table's defaults.
- Columns the user can show/hide, drag, resize and pin (`columnToggle()`, `columnDraggable()`, `columnResizable()`, `columnPinnable()`; drag, resize and pin can be set per column too), remembered in the browser; `sticky()` columns.
- Row expansion built only for opened rows, row actions (inline or as a dropdown) and bulk actions with "select all matching", all checked server side with `authorize()` and a selection limit (`max_selection`).
- `header` and `actions` slots on `<x-datatable>`; `recordKeyName()` for a row key other than the primary key.
- `persistKey()` for two instances of one component; table names that are keys of the state (`page`, `search`...) are refused.
- Bulk actions can be hidden and keep the selection (`keepSelection()`); the bulk bar says when the selection limit is too small to select every match.
- pt_BR translations, publishable (`datatable-lang`) and overridable key by key from the app's own JSON files; the app's `pagination.php` is never overridden.
- Bulk checkboxes show only when a bulk action is visible; a remembered page is dropped when the URL brings another search or other filters; cleared filters leave the URL.
- A URL that carries any of a table's state shows exactly that, without the session filling in the rest; an emptied filter that has a default stays in the URL as empty. Table names that aren't JS identifiers (`my-table`) work, and a data table nested in an expanded row keeps its events to itself.

### Columns

- `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`, `LinkColumn`, `IconColumn`, `ColorColumn`, `FileColumn`, `ProgressColumn`, `RatingColumn`, `RelationColumn`; `copyable()`, `formatUsing()`, `exportUsing()`.
- Dotted names read through relations (`author.name`, `tags.*.name`): eager loaded, searched and filtered with `whereHas`, sorted by a subquery that keeps the relation's own constraints.
- `NumberColumn` and `DateColumn` format for the app's locale; `number.*`/`date.*` config to override. Numbers export as numbers, except codes with a leading zero and numbers longer than 15 digits. A date or a date-time is told by the model's cast or `date()`/`dateTime()`, never by the time being midnight.
- `summarize()` (sum, avg, min, max, count over every listed row), `description()` (header tooltip), `truncate()`, `wrap()`/`nowrap()`, `hidden()`/`visible()` (a closure too); `filterable()` picks a boolean or range filter for boolean, date and number columns. On columns, filters, actions and import fields, `label()` sets and `getLabel()` reads (filters: `placeholder()`/`getPlaceholder()`; actions: `getIcon()`). A misspelt (camelCase) method throws instead of becoming an HTML attribute (`withAttribute()` sets any other); a column that reads a whole model throws.
- Row actions: `url()`, and `route()` with parameters read from the row; an action whose link the row can't make (an empty parameter, an unsafe URL) isn't shown.
- `FileColumn`/`ImageColumn` read their link with `resolveUrl()` (and `FileColumn` its icon with `resolveIcon()`), like `LinkColumn`. Action subclasses get `configure()`; a missing route throws while `app.debug` is on and hides the action otherwise; a confirmed link action opens where the link would (new tab, other site, file). `format()` and `date.format` translate month and day names; booleans export as `1`/`0`; `sortable()`/`summarize()` through a to-many relation throw when the table is built.
- `ImageColumn` shows a list of images; `resolveUrl($value, $row)` on `FileColumn`/`ImageColumn`; MySQL's zero date shows empty and a timestamp string is a date; `NumberColumn` keeps every digit of long numbers and never shows `-0`; sums and averages of non-number columns are localized numbers. A route parameter read through a relation loads it. A link action with `confirm()` no longer navigates before the confirmation.

### Sorting, search and filters

- A header click sorts by that column alone (asc, desc, back to the default); shift-click adds it to a multiple sort, whose order shows on the headers. The primary key is always the last sort, so pages never overlap (`stableSort()`).
- Search across searchable columns with case-insensitive `LIKE` (`ILIKE` on Postgres; through the `whereLike` macro of laravel-builder-macros ^5.2 when installed), full text, or Laravel Scout (`searchUsingScout()`, `scout_limit`); the search term is capped at `max_search_length`.
- `InputFilter` (contains, like a filterable column), `SelectFilter` (only declared options get through, `multiple()`), `BooleanFilter`, `DateRangeFilter` (days in `date.timezone`, `dateOnly()` for a DATE column without a `date` cast), `NumberRangeFilter`, filterable columns, `like()`/`fullText()` modes; an unknown mode name or sort direction throws.
- A saved or typed sort on a column the table can't sort by gives way to the default sort; Back/Forward in the browser brings the search and filters along. Scout hits are listed by relevance when nothing else sorts them, ahead of any order the table's query came with (`Post::latest()`).
- `SelectFilter::options()` (and `filterable(options:)`) take a Collection, an enum class or its cases, and lists of records, read as tallkit's select reads them. Exact matches compare by value on Postgres (numbers, booleans) and as text on SQL Server; `DateRangeFilter` reads a DATE column without a cast as days.
- Exact matches go by the column's type (and keep its index): a value the column can't hold finds nothing on every database. `SelectFilter::options()` also takes a model class or a query, and `filterable(Status::class)` an enum class.
- An exact match on a date column takes no bare time (`10:00`), nor a time column a date, and a column type not known to be text (`jsonb`, `inet`, a Postgres enum, `xml`) is compared as text: neither is a database error any more. A boolean matches `true`/`false`/`1`/`0` only, the same on every database (`yes`/`on` matched on Postgres and SQL Server only). `ColumnType::category()` tells `time` from `date`, and is `null` for an unknown type.
- An exact match on a decimal column takes a decimal comma (`10,50`), and one on a date-time column takes `2026-01-02T10:00` or no seconds, written as the date-time is stored, so SQLite finds it too.

### Export and import

- CSV (league/csv ^9.27) and XLSX (openspout ^4) export of the listed or selected rows, in the table's sort order and the user's column layout; the user picks columns, format and separator (`,` or `;`, Excel-friendly with a BOM). Numbers export as numbers (a DECIMAL too, unless a float would round it) and enums by their value. Exports and imports run in the request; `async($rows)` sends big ones to a queued job, run as the user who started them.
- Import with column mapping (guessed from headers, validated before it is queued), field rules and casts, `fillUsing()`, upserts limited to the records the table lists (by the primary key too, for an export → edit → import round trip), fast batched upserts, atomic imports, and a downloadable error report; an unreadable or empty file is refused under the file field.
- `withMountState()` on the export/import configuration: the component properties a queued job gets back before it builds the table.
- Export/import definition classes (`ExportDefinition`, `ImportDefinition`), events when a job finishes, failure reasons shown in the modal, and `datatable:prune-files` scheduled hourly to delete files nobody downloaded.
- Exported values are guarded against spreadsheet formula injection (an apostrophe in a CSV, numeric text left as is; text cells in an XLSX); job ids are locked against the client.
- Export and import are offered only to users their `authorize()` lets through (`canExport()`/`canImport()` on the builder); a job whose status is gone, or that no worker picks up, can be closed instead of polling forever.
- Background jobs show their progress and can be cancelled, even as they finish; each table has its own background export and import. Every export, in the request or queued, is written to the export disk and downloaded through a short-lived, relative signed URL (`datatable.download`, `download.*` config) that streams it, for whoever started it only; a link whose file is gone says so in the modal. A queued job's status, and a cancel of it, live for `job_status.queued_ttl`; a job that times out, or whose worker died, fails; an atomic import writes no status inside its transaction. A second delivery of a running job (a `retry_after` shorter than the timeout, which is warned about) leaves its status and files alone; `datatable:prune-files` keeps the files of jobs still processing.
- The import error report hides database errors (reported once per import); trailing empty CSV header cells and blank lines are ignored, rows are numbered by their line in the file, and the formula guard's apostrophe (only that one) is taken off on import. An XLSX import reads the following sheets that repeat the header. XLSX cells are cut to Excel's limit and a full sheet goes on in a new one with the header; rows of a following sheet are reported as `Sheet2!5`. An upload of the wrong type or size is refused under the file field, and only a file prepared for the table can be imported.
- Fast upserts write what the model would (`$fillable`/`$guarded`, casts, mutators), never update a record through another unique index, and refuse a partial unique index; a blank upsert key is always a new record; a record hidden by a scope is reported as "outside of this data table". A throwing `castUsing()` fails its row only; values `fillUsing()` changes are forced too. XLSX rows are numbered by their line in the sheet, blank ones included. An interrupted download can be retried.
- The CSV the package exports (`;`, BOM) is accepted back on import, its translated headers are matched automatically, its decimal commas are read back, and a date-time exported in the display timezone is imported back in it. XLSX cells come in as text, like a CSV's. Upsert keys are looked up as the model stores them; expression indexes never back a fast upsert. Download URLs keep the app's subdirectory.

### Internals

- `Support\QueueSetup` holds the job timeouts' defaults and the queue setup warnings; `DataTableStatusStore::lastHeartbeat()` is protected. `CsvDialect::decimalPoint()` is now `normalizeDecimal()`; `LocalPath::ensureDirectoryExists()` is now `ensureParentDirectoryExists()`.

[0.1.0]: https://github.com/datalogix/laravel-datatable/releases/tag/v0.1.0
