# Columns

How a column is made, the options every column type takes, columns on relations and summaries.

## Example

Several column types in one table: the author with an avatar, badges with icons and a switch that saves the row. The settings menu shows and hides them.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->truncate(30),
            UserColumn::make('author')->size('sm')->subtitle(false),
            BadgeColumn::make('status')
                ->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber'])
                ->icons(['draft' => 'pencil', 'published' => 'check', 'archived' => 'archive']),
            ToggleColumn::make('featured'),
        )
        ->toggleableColumns()
        ->perPage(5);
}
```

## Options of every column

A column is made with `make()`, from the name of what it reads and an optional label:

```php
use Datalogix\DataTable\Columns\TextColumn;

TextColumn::make('title');                      // the header reads "Title"
TextColumn::make('created_by', label: 'Author'); // a label of your own
TextColumn::make('author.name');                 // through a relation: see "Columns on relations"
```

The name is an attribute of the row (`title`), or a dotted path through its relations (`author.name`). Without a label, the header is made from the name: `created_at` reads "Created At", `author.name` "Author Name".

Every column type, the [editable ones](editable-cells.md) included, takes the options below. Each one returns the column, so they chain.

The types themselves, each with its own options, are in [Column types](column-types.md), and views and classes of your own in [Your own columns](your-own-columns.md).

### Querying

| Method | What it does |
| --- | --- |
| `sortable()` | Makes the header clickable to sort by the column. `sortable('other_column')` sorts by another database column; `sortable(false)` turns it off. |
| `searchable()` | Includes the column in the table's search box. `searchable('other_column')` searches another database column; `searchable(mode: ...)` changes how it matches. |
| `filterable()` | Adds a filter for the column, chosen by its type (see below). |

Clicking a sortable header sorts by that column alone: ascending, then descending, then back to the table's default (`->sort('created_at', 'desc')` on the builder). Shift-click adds the column to the sorts already there instead, and each sorted header then shows its place among them.

A searchable column matches values that contain what was typed. The `mode` takes a `LikeMode` (`Any`, the default, `StartsWith` or `EndsWith`), a `FullTextMode`, their string values (`'startsWith'`), or `false` for an exact match:

```php
use Datalogix\DataTable\Filters\LikeMode;

TextColumn::make('email')->searchable(mode: LikeMode::StartsWith);
TextColumn::make('code')->searchable(mode: false);   // only the exact code
```

`filterable()` with no arguments gives the filter that suits the column: a `BooleanFilter` (yes or no) for a `BooleanColumn`, a `ToggleColumn` or a `CheckboxColumn`, a `DateRangeFilter` for a `DateColumn`, a `NumberRangeFilter` for a `NumberColumn` or a numeric `InputColumn`, a `SelectFilter` with the same options for a `SelectColumn`, and a text `InputFilter` for every other column. Options make it a `SelectFilter` (`filterable(['draft' => 'Draft'])`, or an enum class: `filterable(Status::class)`), a mode a text filter that matches that way (`filterable(mode: 'startsWith')`). [Filters](../filters-and-search/filters.md#filter-types) describes each filter.

### Display

| Method | What it does |
| --- | --- |
| `label('Another label')` | Changes the header's text. |
| `formatUsing(fn ($value, $row) => ...)` | Changes what the cell shows. The closure gets the value, the row and the column; return text (escaped) or an `HtmlString` (rendered as markup). |
| `align('center')` | Lines up the header, the cells and the summaries: `left`, `center` or `right`. Numbers are right-aligned by default; anything else throws. |
| `truncate(40)` | Cuts text longer than 40 characters with "...", the whole text in a tooltip. On a column that renders markup (a badge, a link), it clips the markup to about that width instead. |
| `nowrap()` / `wrap()` | Keeps the cell's text on one line, or lets it break onto more. Left unset, the table's style decides. |
| `description(...)` | A muted, smaller line under the value: a fixed text, or a closure getting the value and the row. Escaped and not exported; a blank answer shows the value alone. |
| `placeholder('—')` | What a cell shows, muted, for a null or blank value (`0` and `false` are values), through `__()`: a fixed text, or a closure getting the value and the row. The export keeps the empty value. An editable cell keeps its field. |
| `color(...)` | On a `TextColumn`, `NumberColumn` or `DateColumn`, the value's color in light and dark mode: a color name (`red`, `amber`, `green`...), or a closure getting the value and the row (null leaves it as it is). An unknown name throws. |
| `tooltip(...)` | A tooltip on each cell: a fixed text, or a closure getting the value and the row (a blank answer shows none). |
| `headerTooltip('...')` | A tooltip on the header, to explain what the column holds. |
| `copyable()` | Adds a copy-to-clipboard button next to the value. |
| `view('posts.status-cell', ...)` | Renders the cells with a view of yours: see [Your own columns](your-own-columns.md). |

```php
TextColumn::make('title')
    ->formatUsing(fn ($value, $row) => strtoupper($value))
    ->tooltip(fn ($value, $row) => "Updated {$row->updated_at}")
    ->headerTooltip('The title readers see')
    ->truncate(40)
    ->copyable();

TextColumn::make('project.name')
    ->description(fn ($value, $row) => $row->project->client->name);

TextColumn::make('lead.name')->placeholder('—');

DateColumn::make('due_at')
    ->placeholder('No due date')
    ->color(fn ($value, $row) => $row->isLate() ? 'red' : null);
```

The color names are tallkit's: `red`, `orange`, `amber`, `yellow`, `lime`, `green`, `emerald`, `teal`, `cyan`, `sky`, `blue`, `indigo`, `violet`, `purple`, `fuchsia`, `pink`, `rose`, `slate`, `gray`, `zinc` and `stone`. `ProgressColumn`, `RatingColumn` and `RelationColumn` keep a `color()` of their own (the bar's, the stars', the badges').

`copyable()` copies the column's plain export value (the same value `exportUsing()` would transform, and what ends up in an exported file), not whatever markup the column renders — so it works the same way on a `BadgeColumn` or an `ImageColumn` as it does on plain text.

### Export

`exportUsing(fn ($value, $row) => ...)` changes what goes into an exported file and onto the clipboard, without changing the cell. The closure gets the row's own value (not what `formatUsing()` made of it), the row and the column:

```php
DateColumn::make('published_at')->exportUsing(fn ($value, $row) => $value?->format('Y'));
```

Without it, a value exports as plain text: an enum as its value, a date as `Y-m-d H:i:s`, a list joined by commas, markup as the text it shows, and `true`/`false` as `1`/`0`. Some types export in their own way, described with each one in [Column types](column-types.md). See [Export](../export-and-import/export.md).

### Visibility

| Method | What it does |
| --- | --- |
| `hidden()` | The column starts hidden; the user can show it from the "Columns" menu. Takes a bool, or a closure getting the column. |
| `visible()` | The opposite of `hidden()`: `visible(false)` hides it, `visible(fn ($column) => ...)` decides. |
| `toggleable(false)` | Keeps the column out of the show/hide menu: the user always sees it. |

The show/hide menu, dragging, resizing and pinning are off by default: see [Arranging columns](arranging-columns.md), and [Per-column settings](arranging-columns.md#per-column-settings) for `draggable()`, `resizable()`, `pinnable()` and `sticky()`.

### Summaries and HTML attributes

`summarize('sum', 'avg')` shows aggregates under the column: see [Summaries](#summaries).

HTML attributes of a column (and of a filter, an action or the builder) are set with `->withAttribute('class', 'w-10')` (one) or `->attributes([...])` (all of them at once, replacing the others); `->getAttributes()` reads them. A method the class doesn't have, a misspelt one included (`->sortabel()`), is an error.

## Columns on relations

A column can read through relations with a dotted name: `TextColumn::make('author.name')`, `'author.company.name'`, or `'tags.*.name'` for every tag.

```php
TextColumn::make('author.name', label: 'Author')->sortable()->searchable()->filterable();
```

- The relations are eager loaded with the rows (no query per row).
- `->searchable()` and `->filterable()` match through them (`whereHas`).
- `->sortable()` orders by a subquery on the related value — as long as every relation on the way holds a single record (`belongsTo`, `hasOne`...).
- A `sortable()` or `summarize()` column through a to-many relation throws when the table is built.
- A column named after the relation itself (`TextColumn::make('author')`) would read the whole model, so it throws: name the attribute to show (`author.name`), or use a [`UserColumn`](column-types.md#usercolumn) for a user or a [`RelationColumn`](column-types.md#relationcolumn) for a list of records.

## Summaries

`->summarize()` shows aggregates under a column — `sum`, `avg`, `min`, `max`, `count` — over every row the table lists with its search and filters, not only the page on screen.

```php
NumberColumn::make('total')->currency('BRL')->summarize('sum', 'avg'),
TextColumn::make('id')->summarize('count'),
```

- They're all computed in one query, over the table's own query, so its `select`, `groupBy` or `withCount()` stay as they are.
- `count` counts the rows that have a value in the column.
- They're formatted like the column's values (a `NumberColumn`'s locale, decimals and currency, a `DateColumn`'s date format and cast), a count as a plain number.
- Sums and averages of a column that isn't a `NumberColumn` (a rating, a boolean) are shown as a localized number with up to 2 decimals. A `BooleanColumn` sums as 0 or 1, so its sum counts the true rows and its average gives their share.
- A `DateColumn` only takes `min`, `max` and `count`. Any other name throws.
- The column has to be one of the table's own, not one read through a relation.

## Defaults for every column

In a service provider's `boot()`, `configureUsing()` sets what every column of a class gets when it is made, before the table's own settings: `Column::configureUsing(...)` runs for every column, `TextColumn::configureUsing(...)` for every text column (a subclass's included).

```php
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;

TextColumn::configureUsing(fn (TextColumn $column) => $column->sortable());
DateColumn::configureUsing(fn (DateColumn $column) => $column->format('d/m/Y H:i'));
```

A table can still change any of these for one of its columns, since its own settings come after.
