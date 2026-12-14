# Tables

A table is a public method of a Livewire component that uses `InteractsWithDataTable` and returns a `DataTableBuilder` (see [A first table](../getting-started/first-table.md) for a full component).

## Example

A compact, striped table, five rows a page with 5, 10 or 25 to choose from.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable(),
            TextColumn::make('author.name', label: 'Author'),
            DateColumn::make('published_at', label: 'Published')->since(),
        )
        ->dense()
        ->striped()
        ->perPage(5)
        ->perPageOptions([5, 10, 25]);
}
```

## Rendering

Render the table in the component's view with the `<x-datatable>` tag, handing it the builder:

```blade
<x-datatable :builder="$this->table()" />
```

The tag only works inside a Livewire component that uses `InteractsWithDataTable`: it asks the component for the table's state and rows. Rendered anywhere else, it throws.

### HTML attributes

HTML attributes on `<x-datatable>` (`class="mt-4"`, `id`, `data-*`...) go on the wrapper around the table, its class merged with the wrapper's own:

```blade
<x-datatable :builder="$this->table()" class="mt-4" id="posts" />
```

An `x-data` of yours is dropped: the table needs the wrapper's own. Attributes of the `<table>` itself are set on the builder (see [Appearance](#appearance)).

### Slots

Optional slots add your own markup around the table:

| Slot | Where it goes |
| --- | --- |
| `header` | Above the table |
| `actions` | Next to the search and the settings menu, for buttons such as "New post" |
| `empty` | In place of the message of a table with no rows at all (see [Empty tables](#empty-tables)) |
| `empty-search` | In place of the message shown when a search or a filter leaves no rows |

Attributes on the `header` and `actions` slots go on the element that wraps them:

```blade
<x-datatable :builder="$this->table()">
    <x-slot:header class="mb-4"><h2>Posts</h2></x-slot:header>
    <x-slot:actions><tk:button href="/posts/create" label="New post" /></x-slot:actions>
</x-datatable>
```

## The query

`for()` says where the rows come from. Give it a model class, for every record of the model, or a query, for some of them:

```php
DataTableBuilder::make()->for(Post::class);

DataTableBuilder::make()->for(Post::query()->where('team_id', auth()->user()->team_id));
```

A table without `for()` throws as soon as it needs its rows.

`modifyQueryUsing()` changes the query each time the table runs it: for the rows, for an action's record, a selection, an export or an import's matches. Use it for what `for()` can't take once, like a scope that depends on the component:

```php
use Illuminate\Database\Eloquent\Builder;

$builder
    ->for(Post::class)
    ->modifyQueryUsing(fn (Builder $query) => $query->whereBelongsTo($this->category));
```

What the query sets carries over to everything the table does with it:

- the search, the filters and the record a row action runs on are always added on top of the query's own conditions, even an `orWhere()` in it: they never let through a row the query leaves out;
- the relations the columns read (`author` for `author.name`) are eager loaded with the rows; a relation the query already loads with a constraint of its own (`with(['tags' => fn ...])`) keeps it;
- an order the query comes with (`Post::latest()`) applies while the table has no sort of its own; a sort, the user's or `->sort()`, replaces it (see [State](state.md#sorts)).

## Adding columns, filters and actions

`column()`, `filter()`, `action()` and `bulkAction()` each take one or several, added in order:

```php
$builder->column(TextColumn::make('title'), DateColumn::make('created_at'));
```

Each is described in its own guide: [Columns](../columns/columns.md), [Filters](../filters-and-search/filters.md), [Row actions](../actions/actions.md) and [Bulk actions](../actions/bulk-actions.md).

The builder, its columns, filters and actions also have Laravel's `when()`, `unless()` and `tap()`, to add something only in some cases without breaking the chain:

```php
$builder->when(auth()->user()->isAdmin(), fn (DataTableBuilder $table) => $table->bulkAction(BulkAction::delete()));
```

## Building the table once per request

The builder is built again each time it's needed: once to run an action (sort, page, a row action...) and once more to render. That's usually cheap, since it is only configuration. If building it does real work, like a query for a filter's options, make the method a Livewire `#[Computed]` property and read it as `$this->table`: it's then built once per request, and the table reads it the same way.

```php
use Livewire\Attributes\Computed;

#[Computed]
public function table(): DataTableBuilder { /* ... */ }
```

```blade
<x-datatable :builder="$this->table" />
```

Either way, keep the builder as configuration: anything it should remember between requests belongs in the component's properties.

## Pagination

A table shows its rows a page at a time, with the pages and a "per page" select under it:

```php
$builder
    ->perPage(25)
    ->perPageOptions([10, 25, 50, 100]);
```

| Method | What it does | Default |
| --- | --- | --- |
| `perPage(25)` | Rows on a page until the user picks another size | `per_page` in the config, 15 |
| `perPageOptions([...])` | The sizes the footer's select offers | `per_page_options` in the config |
| `paginated(false)` | Every row on one page, with no pagination under the table; `paginated()` turns it back on | on |
| `simplePagination()` | Only previous and next, without counting the rows (see [Big tables](#big-tables)) | off |

The options are each shown once, smallest first, and the `perPage()` size is added to them when it's missing. Anything that isn't a whole number of at least 1 is dropped. `perPageOptions([])` hides the select, and so does a list with a single size.

A page past the last one (an old bookmark, a number typed into the URL) shows the last page, and a page size the table doesn't offer shows its default size.

### Big tables

A full page comes with a `COUNT` of every row the search and filters leave, for the number of pages and the total. On a table of millions of rows that count can take longer than the page itself. `simplePagination()` leaves it out:

```php
$builder->simplePagination();
```

The footer then shows the page the user is on, the "per page" select and the previous and next buttons. What needs the total goes away with it: the number of results, the links to each page and the "select all" of the [bulk bar](../actions/bulk-actions.md), which only takes the rows of the page. Only a page past the last one still counts the rows, to find the last. A table with [summaries](../columns/columns.md) reads every row for them anyway, so it gains little.

## Appearance

The look of the `<table>` comes from tallkit's `<tk:table>`. Three shortcuts cover the common changes:

```php
$builder
    ->dense()          // less padding in every cell
    ->striped()        // a background on every other row
    ->stickyHeader();  // the header stays while the rows scroll
```

Each takes `false` to turn it off again (`->striped(false)`).

A sticky header needs a scroll area with a height to stick in. Give it one through the area's class:

```php
$builder->stickyHeader()->withAttribute('area:class', 'max-h-96');
```

### Table attributes

Every other attribute of `<tk:table>` is set the same way. The `table` key of the config gives every table `hover`, `border`, `verticalLines` and `horizontalLines`, under tallkit's own camelCase names. On one table:

- `->withAttribute('verticalLines', false)` adds or changes one attribute;
- `->attributes([...])` replaces them all, the config's included.

`dense()`, `striped()` and `stickyHeader()` are shortcuts for the `dense`, `striped` and `sticky` attributes.

### Loading overlay

While Livewire loads the next rows, an overlay covers the table. `->loading('spinner')` picks a `tk:loading` variant for it, and `->loading(false)` removes it (config: `loading`).

While the browser applies the column choices it stored (see [Arranging columns](../columns/arranging-columns.md#showing-and-hiding-columns)), placeholder rows (`tk:skeleton`) cover the table.

### Columns users can arrange

Whether users can show and hide, reorder, resize and pin the columns is set per table with `->toggleableColumns()`, `->draggableColumns()`, `->resizableColumns()` and `->pinnableColumns()`, all off by default. `->columnMinWidthCap(300)` sets the most a resizable column's minimum width can be, in pixels (config: `column_min_width_cap`, 400). See [Arranging columns](../columns/arranging-columns.md).

### Row actions in a menu

Row actions show as buttons in the row. `->actionsAsDropdown()` puts them in a menu instead once a row has 3 or more of them; `->actionsAsDropdown(threshold: 1)` always does, and `->actionsInline()` goes back to buttons. See [Row actions](../actions/actions.md#inline-or-in-a-menu).

## Empty tables

With no rows, the table shows tallkit's empty state (`tk:empty`) with one of two messages:

- `emptyMessage()` when the table has no rows at all (config: `empty_message`, "No records found.");
- `emptySearchMessage()` when a search or a filter left no rows, above a "Clear filters" button (config: `empty_search_message`, "No records match the search or filters.").

```php
$builder
    ->emptyMessage('No posts yet.')
    ->emptySearchMessage('No posts match.');
```

Both go through `__()`, so they can be translation keys. "Clear filters" puts the sorts, page, per page, search and filters back to the table's defaults.

To show your own markup instead of either message, fill the `empty` slot (no rows at all) or the `empty-search` slot (a search or filter left none). It goes in a cell as wide as the table:

```blade
<x-datatable :builder="$this->table()">
    <x-slot:empty><tk:button href="/posts/create" label="Write the first post" /></x-slot:empty>
</x-datatable>
```

## Defaults for every table

To give every table of the app the same setting, register it once, in a service provider's `boot()`, rather than repeating it in each table:

```php
use Datalogix\DataTable\DataTableBuilder;

public function boot(): void
{
    DataTableBuilder::configureUsing(fn (DataTableBuilder $table) => $table->perPage(25)->emptyMessage('Nothing here yet.'));
}
```

Set what every table shares there rather than in the config or in each table. The callback runs for every table as it is made, before the table's own method goes on, so what a table sets itself still wins.

Columns have the same: see [Defaults for every column](../columns/columns.md#defaults-for-every-column). `DataTableBuilder::flushConfigurations()` forgets every callback (between tests, say).

## Multiple and named tables

A component can have several tables: each table method is its own table, with its own search, sort, filter and pagination state, kept under its name. The name defaults to the method's name.

### The method that builds a table

The browser finds a table again by that method's name, its key, matched with its case (`postsTable`, not `poststable`). So the method must:

- be public and not static;
- take no required arguments;
- declare the `DataTableBuilder` return type (not `?DataTableBuilder`).

The key is read from the method that calls `make()`. A builder made in a helper (`$this->makeTable()`) or a closure needs `make(key: 'postsTable')`, naming the public method that returns it.

### Naming a table

Pass a name to `make()` to choose another one. It shows in the URL (`?search[posts]=...`), so a short one reads better:

```php
public function postsTable(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')->for(Post::class)->column(TextColumn::make('title'));
}

public function commentsTable(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'comments')->for(Comment::class)->column(TextColumn::make('body'));
}
```

A name can't:

- contain a dot (`posts_list`, not `posts.list`);
- be one of the keys of a table's own state: `sorts`, `sort`, `page`, `perPage`, `search` or `filters`.

Either throws as the table is made.

### A table without a name

`make(name: '')` gives a table no name: its state sits at the root of the URL (`?search=...`). A component holds either one such table or named ones, never both: they would read the same URL keys, so mixing them throws.

How each table's state is kept in the URL and the session is in [State](state.md).

## Properties and methods added to your component

`InteractsWithDataTable` adds public properties and methods to your component. Livewire lets the browser read public properties and call public methods, which is how the table works; it also means a property or method of yours with the same name would clash with them.

**Public properties**, so don't declare your own with the same names:

- `$dataTableStates`, `$sort`, `$page`, `$perPage`, `$search`, `$filters` (the last five are bound to the query string);
- `$dataTableExpandedRows`, `$dataTableBulkRecordKeys`, `$dataTableBulkAllMatching`, `$dataTableFilterDefaults`, `$dataTableResolvedNames`;
- `$dataTableExportJobs`, `$dataTableExportColumns`, `$dataTableExportColumnOrder`, `$dataTableExportFormat`, `$dataTableExportRecordKeys`, `$dataTableExportDelimiter`;
- `$dataTableImportJobs`, `$dataTableImportFile`, `$dataTableImportUploadTable`, `$dataTableImportHeader`, `$dataTableImportFields`, `$dataTableImportMapping` and `$dataTableImportTable`.

**Public methods**:

- `runDataTableAction`, `runDataTableBulkAction`, `updateDataTableCell`, `resolveDataTableBulkConfirmMessage`;
- `sortDataTableBy`, `pageDataTableTo`, `resetDataTableState`, `toggleDataTableRow`, `isDataTableRowExpanded`;
- `resolveDataTableState`, `resolveDataTableRows`, `dataTableModalName`, `dataTableStorageKey`, `exportDataTable`;
- every other method with `DataTable` in its name, in either case (`runDataTableExport`, `openDataTableImport`, `dataTableImportStatus`...).

**Protected helpers** are named the same way (`resolveDataTableBuilder`...), except for:

- `syncSearchFromState`-like ones for each URL-bound property;
- `parseSortQuery`, `parseSearchQuery`, `parseFiltersQuery`, `parsePageQuery`, `parsePerPageQuery`;
- `normalizeSorts`;
- `requireExportConfiguration`, `requireImportConfiguration`;
- `resolveBulkActionRecords`.

Keep `DataTable` and these names out of your own methods.

**Hooks**: it defines `updatedSort()`, `updatedSearch()`, `updatedFilters()`, `updatedPage()`, `updatedPerPage()`, `updatedDataTableStates()` and `updatedDataTableImportMapping()` (the URL-bound ones follow the browser's Back/Forward), so don't declare those either.

**Traits**: it also uses Livewire's `WithFileUploads` and `WithoutUrlPagination`.
