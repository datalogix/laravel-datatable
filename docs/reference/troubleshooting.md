# Troubleshooting

What to check when a table doesn't render, shows up wrong, doesn't react, or an export, import or background job doesn't do what it should, with the error messages the package gives.

## The table doesn't render

### Nothing shows where the table should be

`<x-datatable>` renders nothing for a table without columns: no search, no empty message, no error. Add at least one with `->column(...)` (see [Columns](../columns/columns.md)). A column hidden with `visible(false)` still counts.

### "The `<x-datatable>` component must be rendered inside a Livewire component"

`<x-datatable>` is in a plain Blade view (a controller's view, a layout). It must be in the view of a Livewire component, and that component must use `InteractsWithDataTable`; otherwise the error is "The Livewire component must use InteractsWithDataTable to render `<x-datatable>`." See [A first table](../getting-started/first-table.md).

### "Data table [...] is not defined on the component"

The view, or the browser, asked for a table by a key the component has no method for:

- the key is the method's name, case included: `postsTable`, not `poststable`;
- a builder made in a helper (`$this->makeTable()`) or a closure takes its key from there; give it the public method's name with `make(key: 'postsTable')`.

See [The method that builds a table](../tables/tables.md#the-method-that-builds-a-table).

### "Data table [...] must be a public method without required parameters declaring a DataTableBuilder return type"

The browser calls back with the method's name, so only a method that is safe to run that way is accepted. It must:

- be public and not static;
- take no required parameters;
- declare the `DataTableBuilder` return type (a subclass of it works too): not `?DataTableBuilder`, not a union, not none.

```php
public function table(): DataTableBuilder   // not table(), table(): ?DataTableBuilder or table(int $year)
```

This check guards which component methods the browser can run, so it doesn't bend. See [The method that builds a table](../tables/tables.md#the-method-that-builds-a-table).

### "Unable to automatically determine a unique key for this data table"

`DataTableBuilder::make()` was called from a closure, which has no name to use as the key. Pass it one: `make(key: 'postsTable')`, naming the public method that returns the builder.

### "The data table [...] has no query"

The builder has no `->for(Post::class)` or `->for(Post::query())`. See [The query](../tables/tables.md#the-query).

### "A component can hold either one data table without a name or named ones, not both"

One table of the component was made with `make(name: '')`, which keeps its state at the root of the URL, and another one has a name. Name them all, or keep a single table without a name. See [A table without a name](../tables/tables.md#a-table-without-a-name).

### "The data table name [...] can't contain a dot" or "is reserved"

A table's name goes into the URL and the component's state: it can't contain a dot, nor be `sorts`, `sort`, `page`, `perPage`, `search` or `filters`. Rename the method or pass another `make(name: ...)`. See [Naming a table](../tables/tables.md#naming-a-table).

### "The data table already has a column named [...]"

Two columns of the table have the same name; the same goes for actions ("already has an action named"), bulk actions and filters. Each one is found again by its name when the browser calls back, so give each its own: `TextColumn::make('author.name')` next to `UserColumn::make('author')`, `Action::make('archive')` next to `Action::make('restore')`.

In tests, the usual cause is a `configureUsing()` callback that adds one, registered again by each test: see [Resetting global configuration](testing.md#resetting-global-configuration).

### "The default sort column [...] is not registered as sortable"

`->sort('published_at')` names a column that has no `->sortable()`. Mark the column sortable, or remove it from `->sort()`. See [Sorts](../tables/state.md#sorts).

### "The data table can't sort by [...]: [...] doesn't hold a single record per row"

A `sortable()` column reads through a to-many relation (`tags.name`, `comments.created_at`), which has no single value per row to sort by. Remove `->sortable()` from it, or sort by an aggregate column of your own (`withCount()`, a subquery select). A `summarize()` column read through a relation throws too: "The data table can't summarize [...]: it is read through a relation, not a column of the table's own." See [Columns on relations](../columns/columns.md#columns-on-relations) and [Summaries](../columns/columns.md#summaries).

### "The data table column [...] reads a [...] model"

The column's name points at a relation (`author`), so its value is a model, not something to show. Name the attribute (`author.name`), or use a `RelationColumn`, which needs `->attribute('name')` when it lists models ("The [...] RelationColumn lists models: pick what to show of each with ->attribute()"). See [RelationColumn](../columns/column-types.md#relationcolumn).

### "Unable to resolve a view for [...] automatically"

A column or filter class of your own extends none of the package's classes that have a view. Give it one with `$this->view('columns.my-column')` in its `configure()`. See [Your own columns](../columns/your-own-columns.md#a-subclass).

### "The [...] package is required to ..." or "requires at least one of the following packages"

Export and import read and write files through optional packages: `league/csv` for CSV (and an import's error report, whatever the file's format), `openspout/openspout` for XLSX. Install the one the message names. A Scout search on a model without Laravel Scout's `Searchable` trait fails the same way: "[...] must use the [Laravel\Scout\Searchable] trait to use Scout search." See the [requirements](../getting-started/introduction.md#requirements) and [Laravel Scout](../filters-and-search/search.md#laravel-scout).

### "Data table action [...] has nothing to do" or "Route [...] of data table action [...] is not defined"

An action was given neither `route()`, `url()`, `call()` nor `handleUsing()`, or a `route()` names a route that isn't registered. Both throw while `app.debug` is on; in production the action is left out instead, so a missing button there may be this. See [What an action does](../actions/actions.md#what-an-action-does).

## The table shows up wrong or doesn't react

### Clicking does nothing

The table shows, but sorting, buttons and menus do nothing: the page lacks Livewire's or tallkit's scripts. Check the browser's console first.

- Livewire adds its own scripts unless `livewire.inject_assets` is `false`; then `@livewireScripts` must be in the layout.
- tallkit's scripts are included as [its installation guide](https://github.com/datalogix/tallkit/blob/main/docs/guides/installation.md) describes.
- The table's own script needs nothing of yours: it goes into the page with the first table, through Livewire's `@assets`, also when `inject_assets` is off and when the table first shows up after a click. A page that loads Alpine a second time (an `import Alpine` of your own next to Livewire's) breaks it with the rest of Alpine: Alpine warns about it in the console ("Detected multiple instances of Alpine running").

### Nothing reacts under a Content Security Policy

The table's own script is put inline in the page, and a strict Content Security Policy blocks an inline script without the page's nonce: the console says the script was refused. Set the nonce with `Vite::useCspNonce()`, as for Vite's own tags, in a middleware that runs before the page renders: the table's script then carries it. See [Styles and scripts](../getting-started/installation.md#styles-and-scripts).

### Classes are missing (Tailwind)

The table has no style, or only part of it: your Tailwind build doesn't scan this package, so the classes its views and columns use are never generated. Add the two `@source` lines from [Installation](../getting-started/installation.md#styles-and-scripts), then rebuild your CSS.

A class you pass yourself (`->withAttribute('class', ...)`, `rowAttributes()`, a column's `classes()`) must also be written out in full in a file Tailwind scans: a class put together from pieces (`'bg-'.$color`) is never found. Write each whole class (`$overdue ? 'bg-red-50' : ''`), or list them in a file Tailwind scans.

### A published view breaks

After `php artisan vendor:publish --tag=datatable-views`, your copies in `resources/views/vendor/datatable` win over the package's (see [Publishing](../getting-started/installation.md#publishing)):

- they don't get the package's fixes: delete the ones you haven't changed;
- a Blade directive (`@if`...) inside a `<tk:...>` tag breaks tallkit's compiler; bind the attribute instead (`:target="$x"`, where `null` leaves it out);
- a tallkit control that keeps its own state (a combobox, anything under `wire:ignore`) isn't updated by Livewire after a save: key it by the value it shows (`wire:key="cell-{{ $id }}-{{ md5($value) }}"`), so a new value gets a fresh control.

### A setting is lost after a click

The builder is built again on every request: once to run what the user clicked, once more to render. Anything set on it, or on a column, while handling a click (`$this->table()->perPage(50)`, a property on a column object) is gone by the next request. Keep it in a public property of the component and read it in the method that builds the table. See [Building the table once per request](../tables/tables.md#building-the-table-once-per-request).

### The export or import button doesn't show

Both are in the table's settings menu, and "Export selected" in the bulk bar. They show only when the table has `->exportable()`/`->importable()` and their `authorize()` lets the current user through (see [Who can export and import](../export-and-import/export.md#who-can-export-and-import)). Called some other way, a table without them throws "Data table [...] is not exportable." (or "is not importable."), and a user `authorize()` refuses gets a 403.

## Actions and cells

### An action doesn't show

Its `authorize()` or `visible()` refuses it for that user or row. Delete, in [A first table](../getting-started/first-table.md), needs a `delete` ability in the model's policy. A `route()` action is also left out of a row where an attribute its parameters name is empty, and a `url()` one where the URL is empty or has a scheme like `javascript:`. An editable cell that `editable()` refuses shows disabled instead. See [Visibility and permissions](../actions/actions.md#visibility-and-permissions).

### Clicking an action answers 403 or 404

The server checks again what the browser asks for:

- **403**: the action is hidden or not authorized on that row (`visible()`, `authorize()`), as for a user who called it by hand;
- **404**: the row is not in the table's query any more (deleted by someone else, out of its scope since the page was rendered), or none of a bulk action's rows is.

Reload the page to see the table as it is now.

### "You can select at most ... records at once"

A bulk action or "Export selected" was run on more rows than `max_selection` (1000 by default) allows, and was refused (422), never trimmed. With "Select all" on a bigger result, the bulk bar says so first: "The ... results can't all be selected at once: at most ... can." Raise the limit with `->maxSelection(5000)` on the table, or `null` for none; see [Configuration](configuration.md#state-and-limits).

### An editable cell goes back to its old value

The change was refused, and the reason shows under the cell:

| Message | Why |
| --- | --- |
| "This value is not accepted." | The column doesn't take it: an option a `SelectColumn` doesn't have, text in a `numeric()` input, a rating out of range |
| A validation message ("The Title field must not be greater than 120 characters.") | It fails the column's `rules()` |
| "You may not make this change." | The column's `authorize()` returned false |

A cell disabled by `editable()` is a 403, and a row no longer in the table a 404. See [Validation and authorization](../columns/editable-cells.md#validation-and-authorization).

### "The [...] column can't save to that row itself"

An editable column on a relation (`author.active`), or on rows that aren't Eloquent models, doesn't know how to save. Tell it with `->updateUsing(fn ($record, $value) => ...)`. See [How a change is saved](../columns/editable-cells.md#how-a-change-is-saved).

## State

### Two tables share the URL

Two components on one page share the URL keys (`sort`, `page`, `search`...), so searching in one changes the other. Give one of them a prefix with `dataTableQueryStringPrefix()`; see [Two components on one page](../tables/state.md#two-components-on-one-page).

Two tables of one component don't need this: each keeps its state under its own name (`search[posts]`, `search[comments]`).

### Two instances of a component restore each other's state

Two instances of one component share what they remember in the session and the browser. Give each its own `->persistKey()`; see [Several instances of one component](../tables/state.md#several-instances-of-one-component).

### State comes back after clearing it

The table keeps its state in the session by default, and a visit without any of the table's state in the URL (a menu link, the URL with its query string removed) picks it up again. That is on purpose: see [The session](../tables/state.md#the-session).

- To start over, use "Clear filters" in the settings menu (`resetDataTableState()`): it clears the sorts, page, page size, search and filters, in the session too (see [Clear filters](../filters-and-search/filters.md#clear-filters)).
- To never restore it, turn it off with `->persistState(false)`, or `persist_state` in the config (see [Turning it off](../tables/state.md#turning-it-off)).

A filter with a default value that the user emptied stays in the URL as an empty value (`filters[posts][status]=`), so a reload keeps it empty instead of bringing the default back.

### A sort, page size or search in the URL is ignored

The URL comes from the browser, so the table only takes what it can use from it: a sort on a column that isn't `sortable()`, a page size not in `perPageOptions()`, a search past `max_search_length` (255 characters) is dropped or cut. See [The URL](../tables/state.md#the-url).

## Export, import and queues

### Export stays at "Preparing your export in the background..."

The export, or an import at "0 rows processed so far...", was sent to the queue and nothing has picked it up:

- No queue worker is running, or none listens on the queue the jobs are sent to (`export.queue.name`/`import.queue.name`): run `php artisan queue:work --queue=exports,default` for a queue named `exports`.
- Or the job status is kept in the `array` cache store, which the worker doesn't share with the page. A warning is logged as the job is queued: "The DataTable export status is kept in the [...] cache store, which uses the array driver...". Set `export.job_status.cache_store`/`import.job_status.cache_store` to a store both share (redis, database, file).

Only exports and imports of at least the `async()` threshold go to the queue; without one, everything runs in the request. See [What the queue needs](../export-and-import/queues.md#what-the-queue-needs).

### "The export is no longer being tracked" or "The import is no longer being tracked"

The modal asked for the job's status and the cache no longer had it:

- it expired: a finished or running job's status lives `job_status.ttl` (an hour), a queued one's `job_status.queued_ttl` (a day);
- the cache was cleared or evicted it;
- or the page and the worker don't share the cache (the `array` store, a `file` store on two servers).

Start the export again; for an import, check the table first, since its rows may already be in. See [A shared cache](../export-and-import/queues.md#a-shared-cache).

### A job runs twice, or fails while it still runs

The queue connection's `retry_after` is shorter than the job's timeout, so a second worker picks up the job while the first still runs. A warning is logged when it is queued: "The DataTable export job may run for up to ... seconds ..., but the [...] queue connection hands a job to another worker after ... seconds (retry_after)". Set `retry_after` longer than `export.queue.timeout` (600)/`import.queue.timeout` (900); see [A retry window longer than the timeout](../export-and-import/queues.md#a-retry-window-longer-than-the-timeout).

### A queued export lists other rows, or fails as it starts

The job doesn't take the component along: it makes it again with `Livewire::new()` and builds the table from it, as the user who started it. What the page set on the component (the `$team` a route gave, a property of yours) is lost unless listed in `withMountState(['team'])`, so a query that reads it lists other rows or throws. See [Component properties in a queued job](../export-and-import/export.md#component-properties-in-a-queued-job).

The job also fails, with the modal's "The export failed." or "The import failed.", when:

- the user who started it was deleted meanwhile ("The user who started this job no longer exists.", in the log);
- their guard has no user provider ("The [...] guard has no user provider to find who started this job.");
- `authorize()` refuses them now: the modal says "You are no longer allowed to export this table." (or import).

Any other failure shows the generic message, and the exception goes to the log. See [Who the job runs as](../export-and-import/queues.md#who-the-job-runs-as).

### Download link expired, or 403

The download URL is signed, short-lived and personal:

- **403** after `download.ttl` (300 seconds): the signature expired. Start the export again, or raise `download.ttl`.
- **403** for anyone but whoever started the export: the same user, or the same session for a guest. A link sent to someone else, opened in another browser, or a guest's link after they log in (the session changes), is refused.
- **403** with a `download.domain`: the other host doesn't share the app's session (cookie domain and store); see [Downloads on another domain](../export-and-import/export.md#downloads-on-another-domain).
- **404** for a link already used: a file is handed out once and then deleted.

When the file was pruned meanwhile, the modal says "The export file is no longer available. Start the export again.", and an import's "The error report is no longer available.". See [Downloads](../export-and-import/export.md#downloads).

### The export file is empty, or opens wrong in Excel

The file has the rows the table lists with its current search, filters and sort: clear them first to export everything. Accents show wrong when the file has no BOM (`export.csv.bom`), and everything lands in one column when Excel expects the other separator: pick `,` or `;` in the export modal, or set `export.csv.delimiter`. "Choose at least one column to export." means every column was unticked. See [CSV](../export-and-import/export.md#csv).

### Import says the file can't be used

Shown under the file field, before anything is imported:

| Message | What to do |
| --- | --- |
| "The file could not be read as a valid CSV file." (or XLSX) | The file is empty, has no header, or isn't really that format: save it again from the spreadsheet |
| "Every column of the file needs a name in its first row." | Give each column a header; an empty one at the end of the line is ignored |
| "The file has more than one column named ..." | Rename one of them |
| A file type or size message | Only `csv`/`xlsx`, up to `import.max_file_size` (10240 KB). PHP's `upload_max_filesize` and `post_max_size`, and Livewire's own upload limit (12 MB by default, `livewire.temporary_file_upload.rules`), must allow it too |
| "An import of this table is still running. Wait for it to finish, or cancel it, before sending another file." | Wait, or cancel it from the modal |

See [Uploads](../export-and-import/import.md#uploads).

### Import says a column must be matched

Shown under the mapping's selects:

- "Match at least one file column to a field.": no column of the file is matched; pick a field for at least one.
- "Match a file column to each required field: ...": a `required()` field, or an upsert key, has no column.
- "This field is already matched to another file column.": one field was picked for two columns.

See [Mapping the file's columns](../export-and-import/import.md#mapping-the-files-columns).

### Import rows end up in the error report

The import ran, and some rows failed. The error report says why for each:

- a validation message: the value fails the field's `rules()` or `required()`;
- "A record with the same [...] already exists outside of this data table, so it was not overwritten.": an upsert key matches a record the table's query doesn't list (another team's, say); see [Upserts](../export-and-import/import.md#upserts);
- "No record with [id] ... is listed in this table.": an upsert by the primary key names a record the table doesn't list;
- "This row could not be saved: the database refused it.": a constraint, a missing column default; the database's own message is in the log.

With `atomic()`, a single failing row undoes them all: "Nothing was imported: ... rows have errors. Fix them and import the file again." See [The error report](../export-and-import/import.md#the-error-report) and [Transactions](../export-and-import/import.md#transactions).

### "Upserting [...] requires a unique database constraint on [...]"

A fast upsert (`upsert(..., fast: true)`) writes with the database's own upsert, which needs a unique index on exactly the `uniqueBy` columns. Add one (not a partial one), or drop `fast: true`. See [How rows are matched and written](../export-and-import/import.md#how-rows-are-matched-and-written).
