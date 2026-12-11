# Testing

How your app's tests drive its tables through `Livewire::test()`: rows, search, filters, actions, editable cells, exports, imports and state.

## Before you start

While your app runs its tests (`APP_ENV=testing`, which Laravel's `phpunit.xml` sets), the package adds testing methods to `Livewire::test()`. They aren't registered outside of tests.

A test of a table needs nothing more than a test of any other Livewire component. A few things help:

- **Fake the disk** that exports and imports write to (`export.disk`/`import.disk`, `local` by default) with `Storage::fake('local')`, so their files don't stay behind.
- **The cache** keeps the status of each export and import. The `array` store Laravel's `phpunit.xml` sets is fine in tests: the test, the component and the job run in one process.
- **The queue**: with the `sync` connection Laravel's `phpunit.xml` sets, a queued export or import runs as soon as it is sent. Fake the queue to check that it was sent and to run it yourself (see [Queued exports](#queued-exports)).
- **App-wide defaults** set with `configureUsing()` need clearing between tests (see [Resetting global configuration](#resetting-global-configuration)).

The examples below test this component:

```php
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\InputColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Enumerable;
use Livewire\Component;

class Posts extends Component
{
    use InteractsWithDataTable;

    public function table(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(
                TextColumn::make('title')->searchable()->sortable(),
                InputColumn::make('slug')->editable()->rules('max:120'),
            )
            ->filter(SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']))
            ->action(
                Action::edit()->route('posts.edit'),
                Action::make('publish')->call('publish')->visible(fn (Post $post) => $post->status === 'draft'),
            )
            ->bulkAction(BulkAction::delete()->call('deletePosts'))
            ->exportable()
            ->importable(fn ($config) => $config->field('title', fn ($field) => $field->required()));
    }

    public function publish(Post $post): void
    {
        $post->update(['status' => 'published']);
    }

    public function deletePosts(Enumerable $posts): void
    {
        $posts->each->delete();
    }

    public function render()
    {
        return view('livewire.posts');
    }
}
```

## How the testing methods work

Each testing method takes the table's key first: the name of the method that returns the builder (`table` for `public function table(): DataTableBuilder`). They find the table's state and rows themselves, so a test doesn't need to know where the state lives or what the table is named in the URL (see [Multiple and named tables](../tables/tables.md#multiple-and-named-tables)).

They chain like Livewire's own assertions:

```php
use Livewire\Livewire;

test('editors only see published posts', function () {
    $published = Post::factory()->published()->create();
    $draft = Post::factory()->draft()->create();

    Livewire::test(Posts::class)
        ->filterDataTable('table', 'status', 'published')
        ->assertDataTableSees('table', $published)
        ->assertDataTableDoesntSee('table', $draft)
        ->assertDataTableCount('table', 1);
});
```

Records are given as models or as their keys. A method called on a component without `InteractsWithDataTable` throws "... does not use InteractsWithDataTable.", and one called outside of `Livewire::test()` throws "A data table testing method is called on Livewire::test().".

## Driving a table

These do what the user does in the browser, through the same component methods and state:

```php
test('a post is found by its title', function () {
    $post = Post::factory()->published()->create(['title' => 'Laravel tips']);

    Livewire::test(Posts::class)
        ->searchDataTable('table', 'laravel')
        ->filterDataTable('table', 'status', 'published')
        ->sortDataTable('table', 'title')
        ->pageDataTable('table', 1)
        ->assertDataTableSees('table', $post);
});
```

| Method | What it does |
| --- | --- |
| `searchDataTable($key, $search)` | Types `$search` in the table's search; `''` clears it |
| `filterDataTable($key, $filter, $value)` | Sets a filter, by its name; `''` clears it. A range takes `['from' => ..., 'to' => ...]`, a `BooleanFilter` `'1'` or `'0'` |
| `sortDataTable($key, $column, $multiple = false)` | Clicks a column's header, as `sortDataTableBy()` does (`$multiple`: a Shift click) |
| `pageDataTable($key, $page)` | Goes to a page |

As in the browser, a search, a filter or a page size takes the table back to its first page, and a header that isn't sortable ignores the click.

The page size has no method of its own: set it in the table's state, under its name (the key, unless `make(name: ...)` gave another):

```php
Livewire::test(Posts::class)
    ->set('dataTableStates.table.perPage', 50)
    ->assertDataTableSees('table', $posts);
```

The component's other public methods can be called as the views call them, with the key first: `call('resetDataTableState', 'table')` is the "Clear filters" button, `call('toggleDataTableRow', 'table', $post->id)` opens a row's [expansion](../tables/rows.md#row-expansion).

## Checking the rows

| Method | What it checks |
| --- | --- |
| `assertDataTableSees($key, ...$records)` | The current page lists these records (models, keys, or lists of either) |
| `assertDataTableDoesntSee($key, ...$records)` | The current page doesn't list them |
| `assertDataTableCount($key, $count)` | The table lists this many records, every page counted |

`assertDataTableSees()` and `assertDataTableDoesntSee()` only look at the current page: a record on page 2 isn't "seen" until `pageDataTable('table', 2)`. `assertDataTableCount()` counts the rows the search and filters leave, on every page.

They read the rows the way the table does, through its query, so they check the records, not the HTML. To check what a cell shows (a formatted date, a badge's label), use Livewire's `assertSee()`.

## Actions

Row and bulk actions run through the same component methods as a click, with the same checks: the row is looked up again in the table's own query, and `visible()`/`authorize()` must let it through (see [Visibility and permissions](../actions/actions.md#visibility-and-permissions)).

```php
test('a post is published from its row', function () {
    $post = Post::factory()->draft()->create();

    Livewire::test(Posts::class)
        ->assertDataTableActionVisible('table', 'publish', $post)
        ->callDataTableAction('table', 'publish', $post);

    expect($post->fresh()->status)->toBe('published');
});

test('a published post is not published again', function () {
    $post = Post::factory()->published()->create();

    Livewire::test(Posts::class)
        ->assertDataTableActionHidden('table', 'publish', $post)
        ->callDataTableAction('table', 'publish', $post)
        ->assertForbidden();
});
```

| Method | What it does |
| --- | --- |
| `callDataTableAction($key, $action, $record)` | Runs a row action on a record (a model or its key): refused (403) when it's hidden or not authorized on that row, not found (404) when the table doesn't list the record |
| `callDataTableBulkAction($key, $action, $records)` | Runs a bulk action on records (models or keys): 403 when it's hidden or not authorized, 404 when none of them is listed, 422 above `maxSelection()` |
| `assertDataTableActionVisible($key, $action, $record)` / `assertDataTableActionHidden(...)` | Whether a row action shows on a record: `visible()`/`hidden()` and `authorize()` together |

An action is named after its factory (`Action::edit()` is `edit`) or the name given to `Action::make()` (see [Actions](../actions/actions.md)). An action name the table doesn't have throws "Data table [table] has no action named [...]".

The confirmation (`confirm()`) is asked in the browser, so a test runs the action directly. An action with `route()` or `url()` is a link, not a call to the server: `callDataTableAction()` doesn't follow it. Check that it shows with `assertDataTableActionVisible()`, and its URL with `assertSee(route('posts.edit', $post))`.

"Select all" in the bulk bar runs on every record the search and filters leave, on every page. Call the component method with an empty selection and `true`:

```php
Livewire::test(Posts::class)
    ->searchDataTable('table', 'draft')
    ->call('runDataTableBulkAction', 'table', 'delete', [], true);
```

## Editable cells

Editable cells (see [Editable cells](../columns/editable-cells.md)) have their own methods. A change goes through the same checks as in the browser: the row must be in the table, the column must let it be edited, and the value must be one the column accepts and pass its rules and `authorize()`.

```php
use Datalogix\DataTable\Events\DataTableCellUpdated;
use Illuminate\Support\Facades\Event;

test('a slug is changed from the table', function () {
    Event::fake([DataTableCellUpdated::class]);
    $post = Post::factory()->create(['slug' => 'old']);

    Livewire::test(Posts::class)
        ->editDataTableCell('table', 'slug', $post, 'new')
        ->assertHasNoErrors();

    expect($post->fresh()->slug)->toBe('new');
    Event::assertDispatched(DataTableCellUpdated::class, fn ($event) => $event->previousValue === 'old' && $event->value === 'new');
});

test('a slug too long is refused', function () {
    $post = Post::factory()->create(['slug' => 'old']);

    Livewire::test(Posts::class)
        ->editDataTableCell('table', 'slug', $post, str_repeat('a', 200))
        ->assertDataTableCellRefused('table', 'slug', $post, 'The Slug field must not be greater than 120 characters.')
        ->assertDispatched('datatable-cell-refused');

    expect($post->fresh()->slug)->toBe('old');
});
```

| Method | What it does |
| --- | --- |
| `editDataTableCell($key, $column, $record, $value)` | Changes a cell as the browser does. A row the column doesn't let be edited is a 403 (`assertForbidden()`), one out of the table a 404 (`assertNotFound()`) |
| `assertDataTableCellRefused($key, $column, $record, $message = null)` | The last change was refused, for that reason when `$message` is given |
| `assertDataTableCellEditable($key, $column, $record)` / `assertDataTableCellReadonly(...)` | Whether `editable()` lets the user change the cell on that row |

A refused change leaves its reason in the component's error bag, under the cell's key (`dataTableCells.<key>.<column>.<record key>`), and dispatches the browser event `datatable-cell-refused`, which puts the old value back on screen. The reasons are:

- "This value is not accepted." for a value the column doesn't take (an option a `SelectColumn` doesn't have, text in a `numeric()` input);
- the first message of `rules()`, under the column's label;
- "You may not make this change." when `authorize()` refuses it.

`assertDataTableCellEditable()` only asks `editable()`: `authorize()` gets the new value, so it is checked on the change itself, with `editDataTableCell()` and `assertDataTableCellRefused()`.

A change that went through is checked on the database, like any other save, and with the `DataTableCellUpdated` event, which carries `dataTableKey`, `column`, `record`, `value`, `previousValue` and `componentName`.

## Exports

An export without `async()`, or below its threshold, runs in the request (see [Queues](../export-and-import/queues.md)): the component writes the file to the export disk, then sends the browser to its signed download URL. A test calls the method the export modal calls, then follows the redirect:

```php
use Illuminate\Support\Facades\Storage;

test('posts are exported', function () {
    Storage::fake('local');
    Post::factory()->create(['title' => 'Hello']);

    $test = Livewire::test(Posts::class)
        ->call('exportDataTable', 'table', 'csv', null, ['title'], ',')
        ->assertRedirect();

    $response = $this->get($test->effects['redirect'])->assertDownload();

    expect($response->streamedContent())->toBe("\u{FEFF}Title\nHello\n");
});
```

`exportDataTable($key, $format = 'csv', $recordKeys = null, $columns = null, $delimiter = null)`:

| Argument | What it is |
| --- | --- |
| `$format` | `csv` or `xlsx`; another one throws "Unsupported export format [...]" |
| `$recordKeys` | The keys of the rows to export ("Export selected"), `null` for every row the table lists |
| `$columns` | The column names to export, in order; `null` for every exportable column. None of them exportable is a validation error under `dataTableExportColumns` |
| `$delimiter` | The CSV separator; `null` for the configured or locale's one (see [CSV](../export-and-import/export.md#csv)) |

The file follows the table's current sort, search and filters, so drive the table first to export what the user would. It starts with a UTF-8 BOM unless `export.csv.bom` is off, and is named after the table and the time (`table-2026-12-11-103000.csv`).

The download URL works once, and only for whoever started the export: a second request is a 404, a request from another user or session a 403, and so is one after `download.ttl` (see [Downloads](../export-and-import/export.md#downloads)). `$this->get()` in the same test shares the session, and `actingAs()` the user.

An export the user isn't allowed is a 403 (`assertForbidden()`): see [Who can export and import](../export-and-import/export.md#who-can-export-and-import). When it is done, a `DataTableExportFinished` event is dispatched: fake it with `Event::fake([DataTableExportFinished::class])` to check it (see [Events](../export-and-import/export.md#events)).

### Queued exports

An export of at least the `async()` threshold, of every row, is sent to the queue instead. Fake the queue to check it was sent, then run the job yourself and download the file the way the modal does:

```php
use Datalogix\DataTable\Jobs\ExportDataTableJob;
use Illuminate\Support\Facades\Queue;

test('a big export runs on the queue', function () {
    Storage::fake('local');
    Queue::fake();
    Post::factory()->count(3)->create();

    // ->exportable(fn ($config) => $config->async(2)) on the table
    $test = Livewire::test(Posts::class)
        ->call('exportDataTable', 'table', 'csv')
        ->assertNoRedirect();

    Queue::assertPushed(ExportDataTableJob::class);
    Queue::pushed(ExportDataTableJob::class)->first()->handle();

    $test->call('refreshDataTableExportStatus', 'table')
        ->assertSet('dataTableExportJobs.table.status.status', 'finished')
        ->call('downloadDataTableExport', 'table')
        ->assertRedirect();

    $this->get($test->effects['redirect'])->assertDownload();
});
```

Until the job runs, its status is `processing`, as the modal shows a job waiting for a worker. Without a fake, the `sync` connection runs the job as the export is sent, and the export is already `finished` on the next `refreshDataTableExportStatus`.

The job's arguments are public (`componentName`, `dataTableKey`, `format`, `columns`, `mountState`...), to check in `Queue::assertPushed(ExportDataTableJob::class, fn ($job) => ...)`. The job builds the component again with `Livewire::new()`: a table whose query reads a component property needs it in `withMountState()` (see [Component properties in a queued job](../export-and-import/export.md#component-properties-in-a-queued-job)), and running the job in the test checks that it does.

## Imports

An import takes an uploaded file, has its header read, then runs. The test sets the file the way the modal's file field does, then calls the methods its buttons call:

```php
use Illuminate\Http\UploadedFile;

test('posts are imported', function () {
    Storage::fake('local');

    Livewire::test(Posts::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title\nFirst\nSecond\n"))
        ->call('prepareDataTableImport', 'table')
        ->assertSet('dataTableImportMapping', [0 => 'title'])
        ->call('runDataTableImport', 'table')
        ->assertSet('dataTableImportJobs.table.status.created', 2);

    expect(Post::pluck('title')->all())->toBe(['First', 'Second']);
});
```

| Step | Method | What it does |
| --- | --- | --- |
| 1 | `set('dataTableImportFile', $file)` | Uploads the file (`UploadedFile::fake()->createWithContent()` for a CSV) |
| 2 | `call('prepareDataTableImport', $key)` | Reads the header and guesses the mapping, as "Next: map columns" does |
| 3 | `set('dataTableImportMapping', [...])` | Optional: maps the file's columns another way |
| 4 | `call('runDataTableImport', $key)` | Runs the import, in the request or on the queue |

`prepareDataTableImport()` matches the file's columns to the fields by name or label, as the modal does (see [Mapping the file's columns](../export-and-import/import.md#mapping-the-files-columns)). To map them another way, set `dataTableImportMapping` before `runDataTableImport()`: the field for each file column, by the column's position (`->set('dataTableImportMapping', [0 => 'title'])`), `''` for a column left out. Running without preparing throws "No file was prepared for data table [table]: call prepareDataTableImport() first.".

After an import in the request, `dataTableImportJobs.<key>.status` holds its result:

| Key | What it is |
| --- | --- |
| `status` | `finished`, or `failed` with a `message` |
| `processed`, `created`, `updated` | Rows read, records created, records updated |
| `errorCount` | Rows that failed |
| `rolledBack` | Whether an `atomic()` import was undone |
| `errorReportPath`, `errorReportDisk` | Where the error report is, when a row failed |

### Refused files and mappings

A file or a mapping the import refuses is a validation error, as in the modal:

```php
test('a file without a header is refused', function () {
    Livewire::test(Posts::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', ''))
        ->call('prepareDataTableImport', 'table')
        ->assertHasErrors('dataTableImportFile');
});

test('a file with no matching column is refused', function () {
    Livewire::test(Posts::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "Name\nFirst\n"))
        ->call('prepareDataTableImport', 'table')
        ->call('runDataTableImport', 'table')
        ->assertHasErrors(['dataTableImportMapping' => 'Match at least one file column to a field.']);
});
```

- Under `dataTableImportFile`: a file of the wrong type or too big, an empty one, a header with a column without a name or two of one name, a new file while the table's import still runs (see [Uploads](../export-and-import/import.md#uploads)).
- Under `dataTableImportMapping`: no column mapped, or a required field without one.
- Under `dataTableImportMapping.<position>`: a field mapped to two columns.

### The error report

Rows that fail don't stop the import: they go to the error report, a CSV with the row number, the errors and the row's values. Download it the way the modal does:

```php
test('a row without a title goes to the error report', function () {
    Storage::fake('local');

    $test = Livewire::test(Posts::class)
        ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', "title,slug\nFirst,first\n,second\n"))
        ->call('prepareDataTableImport', 'table')
        ->call('runDataTableImport', 'table')
        ->assertSet('dataTableImportJobs.table.status.errorCount', 1)
        ->call('downloadDataTableImportErrors', 'table')
        ->assertRedirect();

    expect($this->get($test->effects['redirect'])->streamedContent())
        ->toContain('The Title field is required.');
});
```

The report is handed out once, like an export (see [The error report](../export-and-import/import.md#the-error-report)).

### Queued imports

A file of at least the `async()` threshold is imported in a queued job. Fake the bus to check it was sent:

```php
use Datalogix\DataTable\Jobs\ImportDataTableJob;
use Illuminate\Support\Facades\Bus;

Bus::fake();

// ->importable(fn ($config) => $config->async(1000)) on the table, and $bigCsv with 1000 rows or more
Livewire::test(Posts::class)
    ->set('dataTableImportFile', UploadedFile::fake()->createWithContent('posts.csv', $bigCsv))
    ->call('prepareDataTableImport', 'table')
    ->call('runDataTableImport', 'table')
    ->assertSet('dataTableImportJobs.table.status', null);

Bus::assertDispatched(ImportDataTableJob::class);
```

Its status stays `null` until it is first read (`call('refreshDataTableImportStatus', 'table')`). When an import is done, a `DataTableImportFinished` event carries its `result`, in the request and on the queue alike (see [Events](../export-and-import/export.md#events)).

## State in the URL and the session

The table's state is bound to the URL and, by default, kept in the session (see [State](../tables/state.md)). To test a visit with a URL, give the query string to Livewire:

```php
test('a shared link shows its search', function () {
    Post::factory()->create(['title' => 'Hello']);
    Post::factory()->create(['title' => 'Bye']);

    Livewire::withQueryParams(['search' => ['table' => 'Hel'], 'sort' => ['table' => 'title~desc']])
        ->test(Posts::class)
        ->assertSet('dataTableStates.table.search', 'Hel')
        ->assertSet('dataTableStates.table.sorts', ['title' => 'desc'])
        ->assertDataTableCount('table', 1);
});
```

The URL keys hold the table's name (`search[table]`), or have none for a table made with `make(name: '')`, and start with the component's `dataTableQueryStringPrefix()` when it has one. `withQueryParams()` stays for every `Livewire::test()` that follows in the same test.

The session lasts for the whole test, so a second `Livewire::test()` is the user coming back to the page:

```php
test('the search comes back on the next visit', function () {
    Livewire::test(Posts::class)->searchDataTable('table', 'laravel');

    Livewire::test(Posts::class)
        ->assertSet('dataTableStates.table.search', 'laravel')
        ->call('resetDataTableState', 'table')
        ->assertSet('dataTableStates.table.search', '');
});
```

With `persistState(false)` (or `persist_state` off in the config), the second visit starts empty.

## Resetting global configuration

`DataTableBuilder::configureUsing()` and `Column::configureUsing()` (see [Defaults for every table](../tables/tables.md#defaults-for-every-table)) keep their callbacks in static properties, which outlive the app of each test. Registered in a service provider's `boot()`, which runs again for each test, they pile up: by the second test every callback runs twice, and one that adds a column or a filter throws "The data table already has a column named [...]". A test that registers one of its own leaves it for the tests after it.

Forget them after each test, in your base `TestCase`:

```php
use Datalogix\DataTable\Columns\Column;
use Datalogix\DataTable\DataTableBuilder;

protected function tearDown(): void
{
    DataTableBuilder::flushConfigurations();
    Column::flushConfigurations();

    parent::tearDown();
}
```

`Column::flushConfigurations()` forgets the callbacks of every column class (`TextColumn::configureUsing()` included). Config values set with `config([...])` don't need this: each test gets a fresh app.

## Other assertions

Livewire's own assertions still work on the rendered table: `assertSee('No records found.')`, `assertDontSee(...)`, `assertHasErrors(...)`, `assertDispatched(...)` and so on.
