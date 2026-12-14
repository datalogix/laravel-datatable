# Builder reference

Every method of `DataTableBuilder` that configures a table, by subject, with a link to the guide that explains it.

## How to read it

Each method returns the builder, so the calls chain: `DataTableBuilder::make()->for(Post::class)->column(...)->perPage(25)`. Methods that take a `bool` default to `true` and take `false` to turn their option off again. Options of a single column (`sortable()`, `searchable()`, `summarize()`...), filter or action are on that class: see [Columns](../columns/columns.md#options-of-every-column), [Filters](../filters-and-search/filters.md#options-of-every-filter) and [Row actions](../actions/actions.md).

## Making a table

| Method | What it does |
| --- | --- |
| `make(?string $name = null, ?string $key = null)` | Starts a table. `name` is its name in the state and the URL (the method's name by default, `''` for none); `key` names the public method that returns it, when it isn't the one calling `make()`. See [Naming a table](../tables/tables.md#naming-a-table). |
| `configureUsing(Closure $callback)` | Static: runs the callback on every table as it is made, for app-wide defaults. See [Defaults for every table](../tables/tables.md#defaults-for-every-table). |
| `when($value, callable $callback)` / `unless(...)` | Laravel's conditionals: applies the callback only in some cases, without breaking the chain. See [Adding columns, filters and actions](../tables/tables.md#adding-columns-filters-and-actions). |
| `tap(callable $callback)` | Calls the callback with the builder and goes on with the chain. |

## Query

| Method | What it does |
| --- | --- |
| `for(Builder\|string $source)` | Where the rows come from: a model class or a query. See [The query](../tables/tables.md#the-query). |
| `modifyQueryUsing(Closure $callback)` | Changes the query each time the table runs it (rows, actions, selections, exports, imports). See [The query](../tables/tables.md#the-query). |

## Columns

| Method | What it does |
| --- | --- |
| `column(Column ...$columns)` | Adds columns, in order. See [Columns](../columns/columns.md) and [Column types](../columns/column-types.md). |
| `toggleableColumns(bool $enabled = true)` | Lets users show and hide columns from the settings menu. See [Showing and hiding columns](../columns/arranging-columns.md#showing-and-hiding-columns). |
| `draggableColumns(bool $enabled = true)` | Lets users reorder columns by dragging their header. See [Reordering columns](../columns/arranging-columns.md#reordering-columns). |
| `resizableColumns(bool $enabled = true)` | Lets users resize columns by their edge. See [Resizing columns](../columns/arranging-columns.md#resizing-columns). |
| `pinnableColumns(bool $enabled = true)` | Lets users pin columns to the start of the table. See [Pinning columns](../columns/arranging-columns.md#pinning-columns). |
| `columnMinWidthCap(?int $width)` | The most a resizable column's minimum width can be, in pixels. See [Resizing columns](../columns/arranging-columns.md#resizing-columns). |

## Search

| Method | What it does |
| --- | --- |
| `searchUsing(array $columns)` | Searches this list of columns instead of the searchable columns, optionally with a matching mode for each. See [searchUsing()](../filters-and-search/search.md#searchusing). |
| `searchUsingScout(?Closure $callback = null, bool $orderByRelevance = true)` | Searches through Laravel Scout. See [Laravel Scout](../filters-and-search/search.md#laravel-scout). |
| `emptySearchMessage(string $message)` | The message when a search or a filter leaves no rows. See [Empty tables](../tables/tables.md#empty-tables). |

## Filters

| Method | What it does |
| --- | --- |
| `filter(Filter ...$filters)` | Adds filters, in order. See [Filters](../filters-and-search/filters.md#filter-types). |
| `collapsibleFilters(bool $collapsible = true)` | Puts the table's filters in a panel that a "Filters" button opens. See [Filters in a panel](../filters-and-search/filters.md#filters-in-a-panel). |

## Sorting

| Method | What it does |
| --- | --- |
| `sort(string $column, string $direction = 'asc')` | Adds a column to the default sort. See [Sorts](../tables/state.md#sorts). |
| `stableSort(bool $stableSort = true)` | Orders by the primary key last, so ties keep their order between pages (on by default). See [Row order](../filters-and-search/search.md#row-order). |

## Pagination

| Method | What it does |
| --- | --- |
| `perPage(int $perPage)` | Rows on a page until the user picks another size. See [Pagination](../tables/tables.md#pagination). |
| `perPageOptions(?array $options)` | The sizes the footer's select offers; `[]` hides it. See [Pagination](../tables/tables.md#pagination). |
| `paginated(bool $paginated = true)` | `false` shows every row on one page, with no pagination. See [Pagination](../tables/tables.md#pagination). |
| `simplePagination(bool $simplePagination = true)` | Previous and next only, without counting the rows. See [Big tables](../tables/tables.md#big-tables). |

## Actions and selection

| Method | What it does |
| --- | --- |
| `action(Action ...$actions)` | Adds row actions. See [Row actions](../actions/actions.md#row-actions-and-bulk-actions). |
| `bulkAction(BulkAction ...$bulkActions)` | Adds bulk actions, run on the selected rows. See [Bulk actions](../actions/bulk-actions.md#running-on-the-selection). |
| `actionsAsDropdown(int $threshold = 3)` | Puts a row's actions in a menu once it has this many. See [Inline or in a menu](../actions/actions.md#inline-or-in-a-menu). |
| `actionsInline()` | Shows row actions as buttons again. See [Inline or in a menu](../actions/actions.md#inline-or-in-a-menu). |
| `maxSelection(?int $maxSelection)` | The most records a bulk action or a selected-rows export takes; `null` for no limit. See [Running on the selection](../actions/bulk-actions.md#running-on-the-selection). |

## Rows and expansion

| Method | What it does |
| --- | --- |
| `rowAttributes(Closure\|array $attributes)` | HTML attributes for each row's `<tr>`, fixed or from its record. See [Row attributes](../tables/rows.md#row-attributes). |
| `recordUrl(?Closure $url, bool $newTab = false)` | Opens a page when a row is clicked. See [Clickable rows](../tables/rows.md#clickable-rows). |
| `recordKeyName(string $keyName)` | Tells rows apart by another unique attribute than the primary key. See [Row keys](../tables/rows.md#row-keys). |
| `expandable(Closure $callback)` | Adds a panel under each row, built when it is opened. See [Row expansion](../tables/rows.md#row-expansion). |

## Appearance

| Method | What it does |
| --- | --- |
| `dense(bool $dense = true)` | Less padding in every cell. See [Appearance](../tables/tables.md#appearance). |
| `striped(bool $striped = true)` | A background on every other row. See [Appearance](../tables/tables.md#appearance). |
| `stickyHeader(bool $sticky = true)` | Keeps the header in view while the rows scroll. See [Appearance](../tables/tables.md#appearance). |
| `withAttribute(string $name, mixed $value = true)` | Adds or changes one attribute of `<tk:table>`. See [Table attributes](../tables/tables.md#table-attributes). |
| `attributes(array $attributes)` | Replaces every attribute of `<tk:table>`, the config's included. See [Table attributes](../tables/tables.md#table-attributes). |
| `loading(string\|bool $loading)` | The `tk:loading` variant of the overlay shown while rows load; `false` removes it. See [Loading overlay](../tables/tables.md#loading-overlay). |
| `emptyMessage(string $message)` | The message when the table has no rows at all. See [Empty tables](../tables/tables.md#empty-tables). |

## State

| Method | What it does |
| --- | --- |
| `persistState(bool $enabled = true)` | Keeps the table's state in the session too (on by default). See [The session](../tables/state.md#the-session). |
| `persistKey(?string $key)` | A key of its own for what one instance of a component remembers. See [Several instances of one component](../tables/state.md#several-instances-of-one-component). |

## Export and import

| Method | What it does |
| --- | --- |
| `exportable(Closure\|ExportDefinition\|string\|null $definition = null)` | Offers an export (CSV or XLSX), set up by a closure or a definition class. See [Setting it up](../export-and-import/export.md#setting-it-up) and [Definition classes](../export-and-import/export.md#definition-classes). |
| `importable(Closure\|ImportDefinition\|string\|null $definition = null)` | Offers an import, set up by a closure or a definition class. See [Setting it up](../export-and-import/import.md#setting-it-up). |

A queue threshold (`$config->async(5000)`) and the other export and import options are set in those closures: see [Queues](../export-and-import/queues.md#when-an-export-or-import-is-queued).

## Summaries

The builder has no summary method of its own: a column's `summarize()` adds a summary row under the table. See [Summaries](../columns/columns.md#summaries).
