# Filters

Filters narrow the rows by one column or your own query.

## Example

A search box over the title, and a filter for each column, plus one for the author picked from a searchable list.

```php live
use App\Models\Post;
use App\Models\User;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable(),
            BadgeColumn::make('status')->filterable(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
            BooleanColumn::make('featured')->filterable(),
            DateColumn::make('published_at', label: 'Published')->filterable(),
        )
        ->filter(SelectFilter::make('user_id', label: 'Author')->options(User::class)->searchableOptions())
        ->perPage(5);
}
```

## How filters work

A filter is a field the user fills to keep only the rows that match: a status picked from a list, a range of dates, some text. There are two ways to add one:

- **On a column**, with `->filterable()`. The filter is shown in a row under the column headers, in that column's cell (its label is visually hidden, the header says it), and goes away when the column is hidden.
- **On the table**, with `->filter(...)`. The filter is shown above the table, next to the search box, with its label. Use it for a filter that has no column of its own (the author of a post whose author isn't shown) or one that runs your own query.

```php
use Datalogix\DataTable\Filters\SelectFilter;

$builder
    ->column(BadgeColumn::make('status')->filterable(['draft' => 'Draft', 'published' => 'Published']))
    ->filter(SelectFilter::make('user_id', label: 'Author')->options(User::class));
```

Each filter has a name, which keys its value in the table's state: the URL, the session and "Clear filters" (see [State](../tables/state.md)). Two filters of one table, its own or its columns', can't share a name: adding a second one throws. As the user types or picks, the table reloads with the filter applied; an empty value (`null`, `''` or `[]`) applies nothing.

How text, exact and full text matches work, for filters and the search alike, is in [Matching](search.md#matching).

## Filter types

### InputFilter

A text box: it keeps the rows whose value contains what was typed. Use it for names, titles, codes.

```php
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;

$builder->filter(InputFilter::make('title', placeholder: 'Title...'));
$builder->filter(InputFilter::make('code')->like(LikeMode::StartsWith));
```

| Method | What it does | Default |
|---|---|---|
| `like(LikeMode\|string\|null)` | How the text matches: `LikeMode::Any` (contains), `StartsWith`, `EndsWith`, or their names (`'startsWith'`); `null` for an exact match | `LikeMode::Any` |
| `fullText(FullTextMode\|string\|null)` | A full text match instead (see [Full text](search.md#full-text)) | off |

The table waits until the user stops typing for 300 ms before reloading. What was typed is trimmed and cut to `'max_search_length'` (255 characters), like the search. An `InputFilter` ignores an array value (which its text box never sends), unless it has its own `queryUsing()`, which receives the value as it came.

### SelectFilter

A select: the user picks one of the options you give, and the rows whose column holds that option's key are kept. Use it for a status, a category, a foreign key.

```php
use Datalogix\DataTable\Filters\SelectFilter;

$builder
    ->filter(SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']))
    ->filter(SelectFilter::make('tag_id', label: 'Tag')->options(Tag::pluck('name', 'id'))->multiple())
    ->filter(SelectFilter::make('city_id', label: 'City')->options(City::class)->searchableOptions());
```

| Method | What it does | Default |
|---|---|---|
| `options(...)` | The options (see below) | none |
| `multiple()` | Lets the user pick several options: rows matching any of them are kept | one option |
| `searchableOptions()` | A combobox with a search box (tallkit's `tk:combobox`) instead of a plain select, for long lists | plain select |

`options()` takes what tallkit's select takes:

- `value => label` pairs (`['draft' => 'Draft']`), grouped ones, or a `Collection` of them;
- an enum class (`Status::class`) or its cases: each case's value, and its `label()` when it has one, its name otherwise;
- records, as arrays or objects: each one's `id` (or `value`) and `name` (or `label`, `title`, `text`);
- a model class (`City::class`) or a query (`City::query()->orderBy('name')`): its records, read the first time the options are needed, so a request that neither shows nor applies the filter doesn't run the query.

A plain list of options (`['draft', 'published']`) sends its keys (`0`, `1`): give the values as keys (`['draft' => 'Draft']`) when the column holds the text.

The empty option reads "All" (change it with `placeholder`). A `SelectFilter` only ever applies values among its options, and only one of them unless it is `multiple()`: anything else the browser sends is dropped. The picked option is compared to the column as it is (`where`, or `whereIn` for several), so give options whose keys are values the column holds.

`searchableOptions()` is not a column's `searchable()`: it only changes how the options are picked, and has nothing to do with the table's search.

### BooleanFilter

Yes, no, or either: for a boolean column (`active`, `featured`). Picking "Yes" keeps the rows where the column is true, "No" where it is false, "All" applies nothing.

```php
use Datalogix\DataTable\Filters\BooleanFilter;

$builder->filter(BooleanFilter::make('is_active', label: 'Status')->labels('Active', 'Inactive'));
```

| Method | What it does | Default |
|---|---|---|
| `labels($true, $false)` | The words for true and false, translated when shown | `'Yes'`, `'No'` |

It is a `SelectFilter` with the options `'1'` and `'0'`. It picks a single value, so `multiple()` on it throws.

### NumberRangeFilter

Two number inputs, "From" and "To": the rows whose number is between them, both included. Either end can be left empty for "at least" or "at most". Use it for prices, quantities, views.

```php
use Datalogix\DataTable\Filters\NumberRangeFilter;

$builder->filter(NumberRangeFilter::make('price'));
$builder->filter(NumberRangeFilter::make('views')->defaultValue(['from' => 100]));
$builder->filter(NumberRangeFilter::make('amount_cents')->cents()); // "10.50" filters by 1050
```

The filter's label is shown above the two inputs. Its value is `['from' => ..., 'to' => ...]`, which is also the shape of `defaultValue()`. A bound that isn't a finite number is dropped, and the bounds are compared as numbers, not text. With `cents()` (or `cents(1000)`), for an amount stored in the currency's minor unit, the bounds are amounts and are multiplied before the query; a `NumberColumn` with [`cents()`](../columns/column-types.md#numbercolumn) gives its `filterable()` one.

### DateRangeFilter

A range of days picked on a calendar (tallkit's date picker, with presets: Today, Last 7 days...): the rows from one day to another, both included. On a date-time column, the whole of the last day counts.

```php
use Datalogix\DataTable\Filters\DateRangeFilter;

$builder->filter(DateRangeFilter::make('created_at', label: 'Created'));
$builder->filter(DateRangeFilter::make('published_at')->timezone('America/Sao_Paulo'));
```

| Method | What it does | Default |
|---|---|---|
| `timezone(?string)` | The timezone the days are in: a date-time is matched by the day it falls on there | `'date.timezone'` in the config (`null`: the days are compared as stored) |
| `date()` | The column holds dates without a time, matched as they are stored | worked out (see below) |
| `dateTime()` | The column holds date-times: each day is the whole day in the filter's timezone | worked out |

Without `date()` or `dateTime()`, the model's cast decides (`date` or `immutable_date` is a date), or else the column's type in the database. `"author.birthday"` follows the Author model's cast; a column of a joined table (`"authors.birthday"`) only its own type. Call `date()` for a `DATE` column the model doesn't cast to `date`.

The value is a range like `"2026-01-01/2026-01-31"` (what the picker sends) or `['from' => '2026-01-01', 'to' => '2026-01-31']`; a bound that isn't a valid `Y-m-d` date is dropped.

### TrashedFilter

The soft-deleted rows, for a model that uses `SoftDeletes`: "Without deleted" (nothing picked), "With deleted" or "Only deleted".

```php
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Filters\TrashedFilter;

$builder
    ->filter(TrashedFilter::make())
    ->action(
        Action::make('restore')
            ->visible(fn (Post $post) => $post->trashed())
            ->authorize(fn (Post $post) => auth()->user()->can('restore', $post))
            ->handleUsing(fn (Post $post) => $post->restore()),
    );
```

It is a `SelectFilter` named `trashed`, whose values are `'with'` and `'only'`: `->defaultValue('with')` lists the deleted rows from the start. It picks a single value, so `multiple()` on it throws, and so does a model without `SoftDeletes`.

Give the table the model or a query that leaves the deleted rows out (`->for(Post::class)`): on `Post::withTrashed()` they show whatever is picked.

With this filter, whatever it is set to, the table's row and bulk actions, editable cells and "Export selected" also reach deleted rows: that is what lets "Restore" work. Check `trashed()` in the `visible()` of the actions that make no sense on them, and add the filter only for the users who may see deleted rows:

```php
$builder->when(auth()->user()->isAdmin(), fn ($table) => $table->filter(TrashedFilter::make()));
```

## Options of every filter

`make()` takes the name, and optionally a label and a placeholder: `InputFilter::make('title', label: 'Post title', placeholder: 'Title...')`. Without a label, one is made from the name.

| Method | What it does |
|---|---|
| `label(string)` / `placeholder(?string)` | The field's label and placeholder |
| `defaultValue(mixed)` | The value the filter starts with, until the user changes it |
| `column(?string)` | The database column it matches, when the filter is named differently (`->column('posts.status')`); the name still keys its value in the URL |
| `queryUsing(Closure)` | Your own query (see [Custom queries](#custom-queries)) |
| `attributes([...])` / `withAttribute($name, $value)` | HTML attributes of the field |
| `view($view, $data)` | Another view for the filter, or extra data for its view |

A dotted name or column (`author.name`) filters through the relation: the rows whose author matches are kept (`whereHas`).

## Filters from columns

`filterable()` on a column gives it the filter that suits it:

| Column | Filter |
|---|---|
| `BooleanColumn`, `ToggleColumn` | `BooleanFilter` |
| `DateColumn` | `DateRangeFilter`, with the column's timezone and `date()`/`dateTime()` |
| `NumberColumn`, a numeric `InputColumn` | `NumberRangeFilter` |
| `SelectColumn` | `SelectFilter` with the column's options |
| any other column | `InputFilter` |

Its arguments change that:

- **Options** make it a `SelectFilter`: `filterable(['draft' => 'Draft', 'published' => 'Published'])`, or an enum class, `filterable(Status::class)`, or `filterable(options: ...)`.
- **A mode** makes it an `InputFilter` with that match: `filterable(mode: 'startsWith')`, `filterable(mode: false)` for an exact match, or a `FullTextMode`.
- **A string** gives the filter another name, which is also the column it matches: `filterable('author.name')` on a column that shows something else.
- `filterable(false)` removes it.

Otherwise, a column's filter matches the column the table reads for it (`tags.name` for a `RelationColumn` on tags).

## Custom queries

`queryUsing()` replaces the filter's query with yours. The closure gets the query, the value and the filter:

```php
use Datalogix\DataTable\Filters\InputFilter;

$builder->filter(
    InputFilter::make('min_price')->queryUsing(fn ($query, $value) => $query->where('price', '>=', $value))
);
```

The closure isn't called while the value is empty. It gets the value as the browser sent it (an array included), trimmed and cut to `'max_search_length'` when it is text: check it before using it.

## Your own filters

A filter of yours extends `Filter` (or a built-in one, whose view it then keeps). It names its view in `defaultView()` and sets up its query in `configure()`:

```php
use Datalogix\DataTable\Filters\Filter;

class AdminsFilter extends Filter
{
    protected function defaultView(): ?string
    {
        return 'filters.admins';             // resources/views/filters/admins.blade.php
    }

    protected function configure(): static
    {
        return $this->queryUsing(fn ($query, $value) => $query->where('is_admin', filter_var($value, FILTER_VALIDATE_BOOLEAN)));
    }
}

$builder->filter(AdminsFilter::make('admins', label: 'Admins only'));
```

The view binds its field to `$model`, the filter's path in the component's state:

```blade
<tk:switch wire:model.live="{{ $model }}" :$label :$attributes />
```

It also gets:

- `$filter`: the filter itself;
- `$value`: the current value, or the default;
- `$label` and `$placeholder`;
- `$attributes`: what `->attributes()` set;
- `$loadingTarget`: for a `wire:target`, as the built-in filters use it.

The value comes from the browser, so it can be any shape: check it in the query. The query isn't called while the value is empty (`null`, `''` or `[]`). It shows with the other filters, counts for "Clear filters" and is kept in the URL and the session like the built-in ones.

## Filters in a panel

Many filters take up a lot of room above the table. `collapsibleFilters()` puts the table's own filters in a panel, closed to begin with, that a "Filters" button opens:

```php
$builder
    ->filter(/* ... */)
    ->collapsibleFilters();
```

The button says how many filters are narrowing the table, "Filters (2)", a default value included, so a closed panel doesn't hide that some are applied. The filters of columns stay under their headers and aren't counted.

## Clear filters

When the search, a filter, a sort, the page or the page size differs from the table's defaults, a "Clear filters" button appears next to the settings menu. It puts the sorts, page, page size, search and filters back to what the code declares.
