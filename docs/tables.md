# Tables

A table is a public method of a Livewire component that uses `InteractsWithDataTable` and returns a `DataTableBuilder` (see the [README](../README.md#usage) for a full component).

## Rendering

```blade
<x-datatable :builder="$this->table()" />
```

HTML attributes on `<x-datatable>` (`class="mt-4"`, `id`, `data-*`) go on the wrapper around the table, its class merged with the wrapper's own. An `x-data` of yours is dropped: the table needs the wrapper's own.

Two optional slots add your own markup: `header` goes above the table, `actions` next to the search and the settings menu (buttons such as "New post"):

```blade
<x-datatable :builder="$this->table()">
    <x-slot:header class="mb-4"><h2>Posts</h2></x-slot:header>
    <x-slot:actions><tk:button href="/posts/create" label="New post" /></x-slot:actions>
</x-datatable>
```

## Building the table once per request

The builder is built again each time it's needed: once to run an action (sort, page, a row action...) and once more to render. If building it does real work, like a query for a filter's options, make the method a `#[Computed]` property and read it as `$this->table`: it's built once per request, and the table reads it the same way.

```php
use Livewire\Attributes\Computed;

#[Computed]
public function table(): DataTableBuilder { /* ... */ }
```

```blade
<x-datatable :builder="$this->table" />
```

## Pagination and appearance

```php
$builder
    ->perPage(25)                                 // the default page size (config: per_page)
    ->perPageOptions([10, 25, 50, 100])           // what the footer's select offers (config: per_page_options); each once, sorted, the default among them; [] hides it
    ->withoutPagination()                         // every row on one page (->withPagination() turns it back on)
    ->emptyMessage('No posts yet.')               // config: empty_message
    ->loading('spinner')                          // the loading overlay's variant, false for none (config: loading)
    ->actionsAsDropdown()                         // row actions in a menu once a row has 3 or more (->actionsAsDropdown(threshold: 1) always; ->actionsInline())
    ->recordKeyName('uuid')                       // the attribute that identifies a row, the primary key by default
    ->columnMaxMinWidth(300);                     // the most a resizable column's minimum width can be (config: column_max_min_width)
```

The `<table>` itself gets the attributes of `table` in the config (`hover`, `border`, `verticalLines`, `horizontalLines`, as tallkit's `<tk:table>` names them), or of `->setAttributes([...])` on the builder, which replaces them all (add or change one with `->withAttribute('verticalLines', false)`; a camelCase name can't be set through a magic method like `->hover()`).

## Row expansion

```php
$builder->expandable(fn (Post $post) => view('posts.expanded-row', ['post' => $post]));
```

The expansion is only built for rows the user opened (so a heavy one doesn't slow down every page), and an open row stays open across searches, sorting and paging.

## Multiple and named tables

Each table method of a component is its own table — its own search/sort/filter/pagination state, kept under its name, which defaults to the method's name. The table is found again by that method's name (its key, matched with its case: `postsTable`, not `poststable`), so the method must be public, take no required arguments and declare the `DataTableBuilder` return type; a builder made in a helper (`$this->makeTable()`) or a closure needs `make(key: 'postsTable')` naming the public method that returns it. Pass a name to `make()` to choose another one (it shows in the URL: `?search[posts]=...`); it can't contain a dot:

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

`make(name: '')` gives a table no name: its state sits at the root of the URL (`?search=...`). A component holds either one such table or named ones, never both: they would read the same URL keys, so mixing them throws.

A table's name can't be one of the keys of its own state: `sorts`, `sort`, `page`, `perPage`, `search` or `filters`.

## Properties and methods added to your component

`InteractsWithDataTable` adds these **public properties** to the component, so don't declare your own with the same names: `$dataTableStates`, `$sort`, `$page`, `$perPage`, `$search`, `$filters` (the last five are bound to the query string), `$dataTableExpandedRows`, `$dataTableBulkRecordKeys`, `$dataTableBulkAllMatching`, `$dataTableFilterDefaults`, `$dataTableExportJobs`, `$dataTableExportColumns`, `$dataTableExportColumnOrder`, `$dataTableExportFormat`, `$dataTableExportRecordKeys`, `$dataTableExportDelimiter`, `$dataTableImportJobs`, `$dataTableImportFile`, `$dataTableImportUploadTable`, `$dataTableImportHeader`, `$dataTableImportFields`, `$dataTableImportMapping` and `$dataTableImportTable`.

It also adds these **public methods**: `runDataTableAction`, `runDataTableBulkAction`, `resolveDataTableBulkConfirmMessage`, `sortDataTableBy`, `pageDataTableTo`, `resetDataTableState`, `toggleDataTableRow`, `isDataTableRowExpanded`, `resolveDataTableState`, `resolveDataTableRows`, `dataTableModalName`, `dataTableStorageKey`, `exportDataTable`, and every other method with `DataTable` in its name, in either case (`runDataTableExport`, `openDataTableImport`, `dataTableImportStatus`...). Its protected helpers are named the same way (`resolveDataTableBuilder`...), except for `syncSearchFromState`-like ones for each URL-bound property, `parseSortQuery`, `parseSearchQuery`, `parseFiltersQuery`, `parsePageQuery`, `parsePerPageQuery`, `normalizeSorts`, `requireExportConfiguration`, `requireImportConfiguration` and `resolveBulkActionRecords`: keep `DataTable` and these names out of your own methods. It defines the `updatedSort()`, `updatedSearch()`, `updatedFilters()`, `updatedPage()`, `updatedPerPage()`, `updatedDataTableStates()` and `updatedDataTableImportMapping()` hooks (the URL-bound ones follow the browser's Back/Forward), so don't declare those either. It also uses Livewire's `WithFileUploads` and `WithoutUrlPagination` traits.
