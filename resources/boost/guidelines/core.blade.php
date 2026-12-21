@verbatim
## datalogix/laravel-datatable

Server-driven data tables for Livewire 4: a component method returns a `DataTableBuilder`; `<x-datatable>` renders it with tallkit's `tk:` components.

- Installing: add `@source '../../vendor/datalogix/laravel-datatable/resources/views';` and `@source '../../vendor/datalogix/laravel-datatable/src';` to the app's CSS entry (`resources/css/app.css`), next to tallkit's, or Tailwind leaves the table's classes out. The table's JavaScript needs no build; under a Content Security Policy, set the app's nonce with `Vite::useCspNonce()`.
- Use `Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable` and a public method without required parameters that declares the `DataTableBuilder` return type (only those are callable by the table key). Don't declare properties or methods with `DataTable` in their name.
- The trait also owns the `$sort`, `$page`, `$perPage`, `$search` and `$filters` properties and their `updated*()` hooks (`updatedSearch()`...), and already uses `WithFileUploads` and `WithoutUrlPagination`: don't declare those names. `WithPagination` can be added for the component's own paginators: they stay off the URL, where `page` is the tables'.
- Two components with tables on one page share the URL keys (`sort`, `page`, `search`...): override `protected function dataTableQueryStringPrefix(): ?string` in one of them to return a prefix (`'orders_'`, giving `?orders_sort=...`).
- The builder is rebuilt on every request: keep it pure configuration; make the method `#[Computed]` when building it queries the database, and render it with `:builder="$this->table"`.
- Permissions go in `->authorize()`; a method named in `->call()` is public, so check permissions inside it too, or use `->handleUsing()`.
- Exports and imports run in the request unless `$config->async($rows)` (or the `async_threshold` config) sends the big ones to the queue. Queued ones rebuild the component: list the properties the query needs with `->withMountState([...])`.
- `->rowAttributes(fn ($row) => [...])` and `->recordUrl(fn ($row) => route(...))` style and link rows; `<x-slot:empty>`/`<x-slot:empty-search>` replace the empty messages; `when()`/`unless()` work on the builder, columns, filters and actions.
- `->simplePagination()` pages a big table without counting its rows (previous/next only, no "select all"). `->collapsibleFilters()` puts the table's filters in a panel behind a "Filters" button. `->filter(TrashedFilter::make())` lists soft-deleted rows, and lets the row and bulk actions run on them: check `$record->trashed()` in `->visible()`.
- App-wide defaults go in a service provider: `DataTableBuilder::configureUsing(fn ($table) => ...)`, `TextColumn::configureUsing(fn ($column) => ...)`.
- In tests, use `Livewire::test(...)->searchDataTable('table', ...)`, `->filterDataTable()`, `->callDataTableAction()`, `->editDataTableCell()`, `->assertDataTableCellRefused()`, `->assertDataTableSees()`, `->assertDataTableCount()` (see the package's docs/reference/testing.md) instead of setting `dataTableStates` by hand.
- Labels (columns, filters, actions) go through `__()`: pass the English text and translate it in the app's lang files.
- Classes passed to `IconColumn::classes()`, `BooleanColumn::classes()` or `ImageColumn::classes()` must be literal Tailwind classes; `BadgeColumn::colors()`, `ProgressColumn::color()`, `RatingColumn::color()` and `TextColumn::color()` take color names (`'green'`), not classes.
- Every column takes `->description(fn ($value, $row) => ...)` (a muted line under the value, not exported) and `->placeholder('—')` (shown for a null or blank value, not exported); `TextColumn`, `NumberColumn` and `DateColumn` take `->color('red')` or `->color(fn ($value, $row) => $row->isLate() ? 'red' : null)`, a color name. Prefer them to `formatUsing()`, which also changes the export, or a custom `view()`.
- HTML attributes go through `->withAttribute('class', ...)` or `->attributes([...])`; there are no magic attribute methods. Getters are `get*()`/`is*()`/`has*()`, setters have no prefix.
- `ToggleColumn`, `CheckboxColumn`, `SelectColumn`, `InputColumn` and an `->editable()` `RatingColumn` save from the table (`->rules()` adds validation): give them `->authorize(fn ($record, $value) => ...)` unless every user of the table may change the row, and `->updateUsing()` for a relation or a save of your own.
- A refused cell value shows its reason in the cell (no exception to catch); listen to `DataTableCellUpdated` for an audit trail. `SelectColumn::searchableOptions()`/`SelectFilter::searchableOptions()` give a combobox for long lists.
- A column or filter of your own extends a built-in one (or `Filter`) instead of copying the package's views: `defaultView()` returns its view, `configure()` sets it up (a filter's query with `->queryUsing(fn ($query, $value) => ...)`, whose `$value` comes from the browser, so check it). One-off markup needs no class: `->view('posts.status-cell', fn ($value, $row) => [...])`.

<code-snippet name="A data table" lang="php">
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable()->searchable()->filterable())
        ->column(DateColumn::make('created_at')->sortable())
        ->action(Action::edit()->route('posts.edit'))
        ->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'))
        ->exportable(fn ($config) => $config->except(['secret']));
}
</code-snippet>

<code-snippet name="Rendering it" lang="blade">
<x-datatable :builder="$this->table()" />
</code-snippet>
@endverbatim
