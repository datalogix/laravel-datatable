# Import

Users upload a CSV or XLSX file to create or update rows, with validation, upserts and an error report.

## Example

A round trip: export the posts from the settings menu, change a title or a status in the file and import it back, and each row updates the post it came from.

```php
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('id', label: 'ID'),
            TextColumn::make('title')->searchable(),
            BadgeColumn::make('status'),
            NumberColumn::make('views'),
        )
        ->exportable()
        ->importable(fn ($config) => $config->upsert(uniqueBy: ['id']))
        ->perPage(5);
}
```

## Requirements

An import reads its file through the same optional packages as an export, and also needs `league/csv` for its error report: see [Requirements](export.md#requirements).

## Setting it up

`importable()` is set up the way `exportable()` is: with no argument, with a closure getting the import configuration (see [Setting it up](export.md#setting-it-up)), or with a [definition class](export.md#definition-classes). Who may import, whether it runs in the request or on a queue, and the component properties a queued job needs work as for an export: see [Who can export and import](export.md#who-can-export-and-import), [In the request or on a queue](export.md#in-the-request-or-on-a-queue) and [Component properties in a queued job](export.md#component-properties-in-a-queued-job).

### Import options

| Method | What it does |
| --- | --- |
| `field('title', fn ($field) => ...)` | Customizes the field of a column, or adds a field no column has (see [Import fields](#import-fields)) |
| `only([...])` / `except([...])` | Offers only these fields, or every one but these |
| `upsert(uniqueBy: ['slug'])` | Updates the existing record a row matches instead of creating another (see [Upserts](#upserts)) |
| `fillUsing(fn (array $row) => [...])` | Adds or changes attributes on every row before it is saved |
| `atomic()` | All or nothing: one failing row rolls back the whole file (see [Transactions](#transactions)) |
| `chunkSize(500)` | Rows saved per transaction (config: `import.chunk_size`, 200) |
| `async(5000)` | Sends files of that many rows or more to the queue |
| `authorize(fn ...)` | Who may import |
| `withMountState(['team'])` | The component properties a queued job needs |

A fuller import, with each piece explained in [Importing](#importing):

```php
use Illuminate\Support\Carbon;

$builder->importable(fn ($config) => $config
    ->field('title', fn ($field) => $field->required())
    ->field('published_at', fn ($field) => $field->castUsing(fn ($value) => Carbon::parse($value)))
    ->except(['internal_notes'])
    ->upsert(uniqueBy: ['slug'])
    ->fillUsing(fn (array $row) => [...$row, 'team_id' => auth()->user()->team_id]));
```

## Importing

An import goes in three steps, in the import modal:

1. The user uploads a CSV or XLSX file. Its header line is read.
2. The user matches each column of the file to a field of the table (most are matched already, see [Mapping the file's columns](#mapping-the-files-columns)).
3. The import runs: each row is read, cast, validated and saved. The modal then says how many rows were created, updated and failed, with a button to download the [error report](#the-error-report) when some failed.

### Import fields

Every column declared with `->column()` becomes an import field by default, so users can match the file's columns against them without any extra setup:

- the field has the column's label and is optional;
- the model's primary key is never offered (except for an [upsert by it](#upserts));
- a `DateColumn` field reads back the dates its export wrote, a `NumberColumn` field the decimal comma of a CSV for Excel (see [Numbers and dates](export.md#numbers-and-dates)).

`field()` changes a field, or adds one that has no column:

```php
$builder->importable(fn ($config) => $config
    ->field('title', fn ($field) => $field->required()->rules(['max:120']))
    ->field('slug', fn ($field) => $field->label('Permalink')->rules(['alpha_dash']))
    ->field('views', fn ($field) => $field->castUsing(fn ($value) => (int) str_replace('.', '', $value))));
```

| Method | What it does |
| --- | --- |
| `required()` | The file must have a column matched to it, and each row a value |
| `rules([...])` | Laravel validation rules for the value, after `required` or `nullable` |
| `castUsing(fn ($value) => ...)` | Turns the raw text into the value saved; replaces the column's own reading of dates and numbers |
| `label('...')` | The name shown in the mapping and in error messages; the column's label by default |

Each row goes through the fields in this order: an empty value becomes `null` (unless `castUsing()` takes it as it is), the value is cast, the row is validated against the fields' rules, then `fillUsing()` runs and the row is saved.

`only()` and `except()` restrict which fields are offered.

### Mapping the file's columns

When mapping columns, the modal pre-fills each file header with a field of a matching name or label (case- and spacing-insensitive), so the user usually only has to fix mismatches instead of mapping everything by hand. A column left unmapped is not imported.

Before an import runs, the column mapping is checked:

- at least one file column has to be matched;
- every `required()` field and upsert key (but the primary key) needs one;
- no field can take two of them.

The error shows under the selects, which mark the required fields.

### Relation columns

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

### Scoping new records

New records are written through the model, so the table's query constraints (a `where('team_id', ...)` in `for()`) don't carry over to them. Use `->fillUsing()` to add scope attributes such as `team_id` to every row:

```php
->importable(fn ($config) => $config
    ->fillUsing(fn (array $row) => [...$row, 'team_id' => auth()->user()->team_id]))
```

- Attributes it adds are set even when they aren't in the model's `$fillable`, since they come from your code, not from the uploaded file.
- A value it changes in a field of the file is filled like the file's own (a `trim()` doesn't open a guarded column). To force a column the file could also bring, leave it out of the fields (`->except(['team_id'])`) and add it in `fillUsing()`.

### Upserts

Without an upsert, every row creates a record. `upsert()` matches each row to an existing record by one or more columns instead, and updates it; a row that matches none creates one:

```php
->importable(fn ($config) => $config->upsert(uniqueBy: ['slug']))
```

| Argument | What it does |
| --- | --- |
| `uniqueBy: ['slug']` | The columns a row is matched by; at least one, or it throws |
| `updateColumns: ['title']` | Updates only these columns of an existing record (all of the row's by default) |
| `fast: true` | Writes each chunk in a few bulk statements instead of row by row |

An upsert only ever updates records the table itself lists: matches are looked up through the builder's query (`for()`/`modifyQueryUsing()` included), and a row whose key matches a record outside of it is reported as a row error instead of overwriting it.

#### Upserting by the primary key

Upserting by the primary key, `->upsert(uniqueBy: ['id'])`, makes the round trip work: export the table, edit the file in a spreadsheet, import it back, and each row updates the record it came from. Then:

- the `id` column is offered for mapping;
- a row with an empty `id` is a new record;
- an `id` the table doesn't list is a row error, never a record created with that key.

#### How rows are matched and written

The upsert writes what the model would: `$fillable`/`$guarded`, casts and mutators apply, and what `fillUsing()` adds is kept. It fires no model events. On both paths below:

- an integer key matches the way the database compares it, so `007` updates record 7;
- upsert keys are looked up and written as the model stores them (a lowercasing mutator on `email` included);
- a row with a blank key is always a new record.

How a chunk is written:

- **Without `fast`**, the records a chunk updates are looked up for the whole chunk at once, then saved one by one.
- **With `fast: true`**, each chunk is written in a few `insert`/`upsert` statements, as many rows each as the database's limit on bound values allows (SQL Server's 2100 included). A statement the database refuses is split in halves and tried again, until the row it fails on is saved on its own, so a bad row still only fails itself, and is reported once. The first refusal of an import is logged as a warning.

Indexes have limits:

- an expression index (`lower(email)`) can't back the keys; on MySQL, a table with one makes a fast upsert go one row at a time;
- a row that shares the value of another unique index with a record of another key goes through one at a time, so it can't update that record;
- a partial unique index (Postgres, SQLite) can't back a fast upsert.

### Transactions

An import commits one chunk at a time (`chunk_size`, 200 rows by default), with every row in a savepoint of its own: a row that fails is reported and undone alone, and the rest of its chunk still goes in.

For all or nothing instead, make it atomic: if any row fails, nothing is imported. The whole file is still read, so the error report lists every failing row.

```php
->importable(fn ($config) => $config->atomic())
```

An atomic import runs in a single transaction, so:

- it shows no progress until it is done (a status written from inside it would stay uncommitted in a cache kept in the database);
- it only sees a cancel the database lets it read.

Since rows are written inside a transaction, anything a model observer or event sends out (a job, a mail...) should wait for the commit (`ShouldQueueAfterCommit`, `afterCommit()`), or it may go out for a row that is then rolled back.

### The error report

The error report of an import is a CSV file that says which rows failed and why: a validation message, or that the database refused the row. A row the database refused says only that: the database's own message, with its SQL and other rows' values, goes to the log, once per import.

When the file is read:

- an empty CSV header cell at the end of the line (`name;email;;`, as Excel saves it) is ignored;
- blank lines are skipped, and the report still names each row by its row in the file (a quoted value spanning several lines is one row), or `Sheet2!5` on a following sheet of an XLSX file;
- the apostrophe an export put in front of a formula-like value (`'=SUM(A1)`) is taken off again when the file is imported back, and only that one: `'-5` stays as it is;
- a value that already started with that apostrophe (`'=x` typed into a cell) can't be told apart, and comes back without it.

Its download works like an export's: see [Downloads](export.md#downloads).

### Uploads

Uploads are checked before anything is imported, and a refusal shows under the file field:

- a file of the wrong type or bigger than `import.max_file_size` (in kilobytes, 10240 by default, the size the hint under the field states) is refused. A value above tallkit's `upload.max_size` for CSV and XLSX (its `default`, 20480 KB) needs that one raised too: tallkit caps the field and Livewire's temporary upload at it;
- a file that is empty, or whose header has a column without a name or two columns of one name, is refused;
- a file is imported only after it was prepared (its header read) for that table;
- while a table's import is still running, a new file for that table is refused; one that finished, failed or was cancelled makes way for it.

## File formats

How files are written, and how numbers and dates come back from an export, is in [File formats](export.md#file-formats).

### CSV

Imported CSV files may use `,`, `;`, tab or `|` (detected from the header line, the first one that isn't blank), in UTF-8 or Windows-1252, the "CSV" an older Excel saves.

### XLSX

When an XLSX file is imported:

- date and time cells come in as `Y-m-d`/`Y-m-d H:i:s` strings, the same as a CSV has;
- the file doesn't say whether a cell is a date or a date-time, so a date-time at exactly midnight comes in as `Y-m-d` (a `date` rule or cast takes both);
- the file is read sheet after sheet as long as each one starts with the same header (as a big export writes it);
- every cell comes in as text, like a CSV's, so a rule like `string` or `digits` sees the same value from both.

## Events

When an import is done, a `DataTableImportFinished` event is dispatched: see [Events](export.md#events) for what it carries and a listener.
