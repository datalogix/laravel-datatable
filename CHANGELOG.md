# Changelog

All notable changes to this package are documented in this file.

## [Unreleased]

First release (0.1.0).

### Tables

- `DataTableBuilder` declared as a method of a Livewire component (plain or `#[Computed]`, with a `DataTableBuilder` return type) and rendered with `<x-datatable>`; several tables per component, each with its own state.
- A table method takes no required arguments: a key naming one (`tableFor(string $type)`) is refused like any other method that isn't a table. Keys are matched with their case.
- Built on the `tk:` components of [datalogix/tallkit](https://github.com/datalogix/tallkit) ^0.2; requires Laravel 12.14+ or 13 and Livewire ^4.4.8 (earlier 4.x releases have known XSS and authorization-bypass advisories).
- State (sorts, page, per-page, search, filters) kept in the URL and, by default, in the session (`persist_state`); a "Clear filters" button puts it back to the table's defaults.
- A URL that carries any of a table's state shows exactly that, without the session filling in the rest; a remembered page is dropped when the URL brings another search or other filters; cleared filters leave the URL, and an emptied filter that has a default stays in it as empty.
- `persistKey()` for two instances of one component; table names that are keys of the state (`page`, `search`...) are refused.
- A component holds either one table without a name (`make(name: '')`) or named ones: mixing them throws, since both would read the same URL keys. Table names that aren't JS identifiers (`my-table`) work, and a data table nested in an expanded row keeps its events to itself.
- `header` and `actions` slots on `<x-datatable>`; HTML attributes on it go on the wrapper around the table, its class merged (an `x-data` of the tag's own is dropped). `recordKeyName()` for a row key other than the primary key.
- Pagination with `perPage()`/`perPageOptions()`/`withoutPagination()`, `emptyMessage()` and `loading()`; the page number typed into the pagination is sent when it changes (Enter, leaving the field); the pagination is a labelled `nav`.
- Row expansion (`expandable()`) built only for the rows the user opened, which stay open across searches, sorting and paging.
- pt_BR translations, publishable (`datatable-lang`) and overridable key by key from the app's own JSON files; the app's `pagination.php` is left alone.

### Columns

- `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`, `LinkColumn`, `IconColumn`, `ColorColumn`, `FileColumn`, `ProgressColumn`, `RatingColumn`, `RelationColumn`; `copyable()`, `formatUsing()`, `exportUsing()`.
- Columns the user can show/hide, drag, resize and pin (`columnToggle()`, `columnDraggable()`, `columnResizable()`, `columnPinnable()`, `columnMaxMinWidth()`; drag, resize and pin can be set per column too), remembered in the browser; `sticky()` columns.
- Dotted names read through relations (`author.name`, `tags.*.name`): eager loaded, searched and filtered with `whereHas`, sorted by a subquery that keeps the relation's own constraints; `sortable()`/`summarize()` through a to-many relation throw when the table is built.
- `summarize()`: sum, avg, min, max and count over every listed row (a joined table's column only when the query selects it by name, aliased next to a `*`); sums and averages of non-number columns are localized numbers.
- `description()` (header tooltip), `truncate()`, `wrap()`/`nowrap()`, `hidden()`/`visible()` (a closure too); `filterable()` picks a boolean or range filter for boolean, date and number columns.
- On columns, filters, actions and import fields, `label()` sets and `getLabel()` reads (filters: `placeholder()`/`getPlaceholder()`; actions: `getIcon()`). A misspelt (camelCase) method throws, and `withAttribute()` sets any HTML attribute; a column that reads a whole model throws.
- A column's view comes from `defaultView()`, so a subclass's `configure()` keeps it; a subclass of a built-in column renders with its parent's view.
- `NumberColumn` and `DateColumn` format for the app's locale, with `number.*`/`date.*` config to override; `format()` and `date.format` translate month and day names.
- Numbers round half up everywhere (2.5 is 3, with intl or without it, long numbers included, decimals kept); a long currency value shows the currency's decimals and symbol; `NumberColumn` keeps every digit of long numbers, never shows `-0`, shows an int-backed enum as its number and treats `decimals()` below zero as 0.
- A date or a date-time is told by the model's cast or `date()`/`dateTime()`, never by the time being midnight; MySQL's zero date shows empty and is neither exported nor copied; a timestamp string is a date-time. Text a `DateColumn`'s `formatUsing()` gives (`d/m/Y`, "2 days ago") is shown as it is; only a date it gives is formatted by the column.
- `FileColumn`/`ImageColumn` build their link with `resolveUrl($value, $row)` (and `FileColumn` its icon with `resolveIcon()`), like `LinkColumn`; `FileColumn` keeps `#` and `?` in a disk path's file name, shows a URL's file name decoded and picks a signed URL's icon by its file's extension. `ImageColumn` shows a list of images, loaded lazily.
- `UserColumn::make('author')` sorts, searches and filters by `author.name`, shows nothing for a row without an author, and a user given as an array exports only its name.
- `RelationColumn` lists enums by their value, drops items with nothing to show, keeps markup its `formatUsing()` gives in its badges, and its "+N" chip reads "N more".
- `BadgeColumn` shows what it exports (`false` as "0", a model refused); `BadgeColumn`/`IconColumn` take `color()`/`icon()` from enums, pure ones too.
- `LinkColumn`/`ColorColumn` show enums and lists as they export (a model throws, as on export); `LinkColumn` renders no link for an empty value; `ColorColumn` takes enums and shows the text of a value that is no color.
- `RatingColumn`/`ProgressColumn` show nothing for no value (0 still shows) and take markup from `formatUsing()`; the progress bar is named after its column.
- `BooleanColumn` uses the `check` and `close` icons and, like `RatingColumn`, `IconColumn` and a `ColorColumn` swatch without text, tells screen readers its value. The column settings menu uses the `view-column` and `refresh` icons.

### Actions

- Row actions: `url()`, `route()` with parameters read from the row, `call()` and `handleUsing()`, which replace each other; an action with none of them throws while `app.debug` is on and isn't shown otherwise.
- `Action::show()`, `Action::edit()`, `Action::delete()` and `BulkAction::delete()` come with their name, icon and variant; `variant()` and `isDanger()`. The delete actions ask before running (`confirm(null)` for no question); a fixed `confirm()` message is translated.
- Row actions inline, or as a dropdown once a row has enough of them (`actionsAsDropdown($threshold)`, `actionsInline()`).
- A row action's `label()` and `icon()` take a closure of the row; a label closure that gives nothing falls back to the action's label.
- An action whose link the row can't make (an empty parameter, an unsafe URL) isn't shown; a missing route throws while `app.debug` is on and hides the action otherwise. A route parameter read through a relation loads it (a relation method needs its return type declared, or `resolveRelationUsing()`); a parameter value named like another model method (`restore`, `approve`) goes to the route as it is, without calling it.
- A link action with `confirm()` navigates only once confirmed, and then opens where the link would (new tab, other site, file). Action subclasses get `configure()`.
- Bulk actions with "select all matching"; actions are checked server side with `authorize()` and a selection limit (`max_selection`); the bulk bar says when the selection limit is too small to select every match. Without a limit, "select all" hands the action, `authorize()` and `confirm()` a `LazyCollection` read a chunk at a time by key (`BulkAction` takes any `Enumerable`).
- Bulk actions can be hidden and keep the selection (`keepSelection()`); bulk checkboxes show only when a bulk action is visible.
- `runDataTableAction` with a key that isn't a plain one is a not found. The records a row or bulk action runs on come with the relations the columns read, like the rendered rows (`Model::preventLazyLoading()` safe).

### Sorting, search and filters

- A header click sorts by that column alone (asc, desc, back to the default); shift-click adds it to a multiple sort, whose order shows on the headers and is told to screen readers. The primary key is always the last sort, so pages never overlap (`stableSort()`).
- A saved or typed sort on a column the table can't sort by gives way to the default sort; Back/Forward in the browser brings the search and filters along.
- Search across searchable columns with case-insensitive `LIKE` (Laravel's own `whereLike()`, `ILIKE` on Postgres), full text, or Laravel Scout (`searchUsingScout()`, `scout_limit`); the search term, and the search box, are capped at `max_search_length`. Scout hits are listed by relevance when nothing else sorts them, ahead of any order the table's query came with (`Post::latest()`).
- `InputFilter` (contains, like a filterable column), `SelectFilter` (only declared options get through, `multiple()`), `BooleanFilter` (one value: `multiple()` throws), `DateRangeFilter` (days in `date.timezone`, `dateOnly()` for a DATE column without a `date` cast; a relation column follows the related model's cast, a joined table's column its own type), `NumberRangeFilter`, filterable columns, `like()`/`fullText()` modes; an unknown mode name or sort direction throws.
- `SelectFilter::options()` (and `filterable(options:)`) take a Collection, an enum class or its cases, lists of records (read as tallkit's select reads them), a model class or a query; `filterable(Status::class)` takes an enum class. A `SelectFilter` offers "All" as its empty option, like a `BooleanFilter`.
- A range filter shows its label above "From" and "To" inputs, grouped in a `fieldset`; filters pick their view with `defaultView()` too, so a subclass overriding `configure()` keeps the range view.
- Exact matches go by the column's type (and keep its index): a value the column can't hold finds nothing on every database; numbers and booleans compare by value on Postgres, and as text on SQL Server.
- An exact match on a date column takes no bare time (`10:00`), nor a time column a date, and a column type not known to be text (`jsonb`, `inet`, a Postgres enum, `xml`) is compared as text. A boolean matches `true`/`false`/`1`/`0` only, the same on every database. `ColumnType::category()` tells `time` from `date`, and is `null` for an unknown type.
- An exact match on a decimal column takes a decimal comma (`10,50`), and one on a date-time column takes `2026-01-02T10:00` or no seconds, written as the date-time is stored, so SQLite finds it too.
- A table built on a query with `orWhere()` (in `for()` or `modifyQueryUsing()`) keeps search, filters, row and bulk actions, summaries, exports and imports within its rows: its wheres are grouped before the table adds its own.

### Export and import

- CSV (league/csv ^9.27) and XLSX (openspout ^4.19 or ^5.0) export of the listed or selected rows, in the table's sort order and the user's column layout; the user picks columns, format and separator (`,` or `;`, Excel-friendly with a BOM). Numbers export as numbers (a DECIMAL too, unless a float would round it), whole up to 15 significant digits in a CSV and an XLSX alike; codes with a leading zero and longer numbers stay text; enums export by their value and booleans as `1`/`0`.
- Exports and imports run in the request; `async($rows)` sends big ones to a queued job, run as the user who started them (logged in with the guard the request uses, or any other configured guard). `withMountState()` on the export/import configuration lists the component properties a queued job gets back before it builds the table; a model (or a collection of models) goes to the job as its identifier, like a job property, and the job gets it fresh from the database.
- Export/import definition classes (`ExportDefinition`, `ImportDefinition`) as an alternative to a closure. Export and import are offered only to users their `authorize()` lets through (`canExport()`/`canImport()` on the builder).
- Import with column mapping (guessed from headers, translated headers included), field rules and casts, `fillUsing()`, upserts limited to the records the table lists (by the primary key too, for an export → edit → import round trip), fast batched upserts, atomic imports, and a downloadable error report.
- The mapping step marks required fields and refuses to run until every `required()` field and upsert key (but the primary key) has a file column; it flags a field matched to two file columns as soon as it opens.
- `upsert(updateColumns: [...])` limits the update to those columns, fast or not, and `upsert(uniqueBy: [])` throws. Upsert keys are looked up as the model stores them; a blank key is always a new record; a record hidden by a scope is reported as "outside of this data table", in a translated row error that leaves the import's error report alone.
- Fast upserts write what the model would (`$fillable`/`$guarded`, casts, mutators), never update a record through another unique index, refuse a partial unique index, and are never backed by an expression index (on MySQL, a table with one goes one row at a time). A throwing `castUsing()` fails its row only, and a failed row is reported once even when its chunk goes one row at a time; values `fillUsing()` changes are forced too. An integer key matches as the database compares it (`007` updates record 7).
- Import reads files the way a spreadsheet shows them: the CSV the package exports (`;`, BOM, decimal commas, thousands points like `1.234,56`) is read back; trailing empty CSV header cells and lines of nothing but separators or spaces are skipped, before the header too; XLSX cells come in as text, a time cell as `08:30:00`, a negative duration with its sign, an error cell as its text (`#N/A`); a blank first sheet is passed over and the following sheets that repeat the header are read; a date-time exported in the display timezone is imported back in it.
- Rows are numbered in the error report by their line in the file (`Sheet2!5` on a following XLSX sheet, blank lines included); database errors are hidden from it and reported once per import; the formula guard's apostrophe (only that one) is taken off on import.
- An upload of the wrong type or size, or an unreadable or empty file, is refused under the file field (a sheet libxml can't parse is an unreadable file), and only a file prepared for the table can be imported. A new file is refused while the table's import is still running. A file a remote disk can't read for an import, or won't take for an export, fails the job.
- Exported values are guarded against spreadsheet formula injection (an apostrophe in a CSV, numeric text left as is; text cells in an XLSX); XLSX cells are cut to Excel's limit and a full sheet goes on in a new one with the header. Job ids are locked against the client.
- Every export, in the request or queued, is written to the export disk and downloaded through a short-lived, relative signed URL (`datatable.download`; its domain, prefix, middleware and link lifetime come from the `download.*` config; with a domain, the URL is absolute on it and needs the app's session there) that streams it, for whoever started it only, keeps the app's subdirectory and can be retried when interrupted; a link whose file is gone says so in the modal.
- Background jobs show their progress and can be cancelled, even as they finish; each table has its own background export and import; a job whose status is gone, or that no worker picks up, can be closed. A queued job's status, and a cancel of it, live for `job_status.queued_ttl`; an atomic import writes no status inside its transaction.
- A job that times out, or whose worker died, fails; one that had already finished (a slow finished-event listener ran into the timeout) stays finished and keeps its file. A second delivery of a running job (a `retry_after` shorter than the timeout, which is warned about, as is a status cache with the `array` driver) leaves its status and files alone.
- `DataTableExportFinished` and `DataTableImportFinished` events carry the component (`componentName`) and the user who started the job (`startedBy`, `['guard' => ..., 'id' => ...]`, for a queued listener that has no logged-in user); the export one also carries the file name the user downloads (`filename`). A listener that throws is reported without failing the job; wrong event arguments still throw.
- The modals report failure reasons, keep a refused export open with its error under the columns (grouped under a "Columns" label), refuse an export with no column, ignore a stray Download call while an export runs, and show the import result even after its error report was downloaded; they tell screen readers the confirmation message and each change of a job's status, without reading out every progress update.
- `datatable:prune-files`, scheduled hourly, deletes files nobody downloaded, keeps the files of jobs still processing or queued, and says how many it deleted.

[Unreleased]: https://github.com/datalogix/laravel-datatable
