# Filters and search

## Filters

Filters can be attached directly to a column via `->filterable()`, or added independently:

```php
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;

$builder
    ->filter(InputFilter::make('title', placeholder: 'Title...'))                       // contains what was typed
    ->filter(SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']))
    ->filter(SelectFilter::make('tag')->options(Tag::pluck('name', 'id'))->multiple())  // any of the picked options
    ->filter(SelectFilter::make('state')->options(State::class))                        // an enum's cases (label() when it has one); records ([['id' => 1, 'name' => 'A']]), a model class or a query work too
    ->filter(BooleanFilter::make('is_active')->labels('Active', 'Inactive'))            // yes, no, or either
    ->filter(DateRangeFilter::make('created_at', label: 'Created'))                     // from one day to another, both included, in date.timezone (->timezone(), ->dateOnly() for a DATE column without a `date` cast; "author.birthday" follows the Author model's cast, a joined table's column its own type)
    ->filter(NumberRangeFilter::make('price')->defaultValue(['from' => 10]));           // a minimum and/or a maximum
```

`filterable()` gives a `BooleanColumn` a `BooleanFilter`, a `DateColumn` a `DateRangeFilter`, a `NumberColumn` a `NumberRangeFilter`, and any other column an `InputFilter`; with options (`filterable(['a' => 'A'])`, or an enum class: `filterable(Status::class)`) it is a `SelectFilter`, with a mode (`filterable(mode: 'startsWith')`) an `InputFilter`. A filter named differently from the database column it matches says which one with `->column('posts.status')` (the name still keys its value in the URL). A plain list of options (`['draft', 'published']`) sends its keys (`0`, `1`): give the values as keys (`['draft' => 'Draft']`) when the column holds the text.

An `InputFilter` matches values that contain what was typed; `->like(LikeMode::StartsWith)` changes how, `->like(null)` makes it an exact match and `->fullText()` a full text one. A `SelectFilter` only ever applies the values among its options, and only one of them unless it is `multiple()`: anything else the browser sends is dropped, and so is a date or number range bound that isn't one. A `SelectFilter` offers "All" as its empty option, like a `BooleanFilter`; a `BooleanFilter` picks a single value, so `multiple()` on it throws. A range filter shows its label above "From" and "To" inputs.

When the search, a filter, a sort, the page or the page size differs from the table's defaults, a "Clear filters" button appears next to the settings menu: it puts the sorts, page, page size, search and filters back to what the code declares. An `InputFilter` ignores an array value, unless it has its own `->query()`, which receives the value as it came.

For fully custom filtering logic, use `->query()`:

```php
use Datalogix\DataTable\Filters\InputFilter;

$builder->filter(
    InputFilter::make('min_price')->query(fn ($query, $value) => $query->where('price', '>=', $value))
);
```

## Search

By default, search runs over every column marked `->searchable()`. Override it explicitly, or delegate to [Laravel Scout](https://laravel.com/docs/scout):

```php
use Datalogix\DataTable\Filters\LikeMode;

$builder->searchUsing(['title', 'body']);                          // "contains", like ->searchable()
$builder->searchUsing(['title' => LikeMode::StartsWith, 'code' => false]); // a mode, or false/null for an exact match

// or

$builder->searchUsingScout(fn ($scoutBuilder) => $scoutBuilder->where('published', true));
```

With Scout and no sort to follow (the user's or the table's default), the hits are listed in the order the engine ranked them, best match first; `->searchUsingScout(orderByRelevance: false)` lists them by primary key instead. Scout search asks the engine for up to 1000 hits (`'scout_limit'`), since engines otherwise return a single page of 20; call `->take()` in the callback to choose your own.

The search term is cut to 255 characters (`'max_search_length'`, `null` for no limit).

Rows are always ordered by the primary key last, after any sort, so rows that tie on the sorted column keep a stable order between pages (grouped, distinct and union queries are left alone). Turn it off with `->stableSort(false)`.

## Matching

Text search and filters use a `like`-based match, which ignores case on every database and matches `%` and `_` literally. It goes through Laravel's own `whereLike()`, run as `ILIKE` on Postgres — a plain `LIKE` there would tell "Ada" from "ada". Whether accents are ignored depends on the column's collation.

An exact match (a `SelectFilter`, a `false` mode) compares by the column's type on every database, and still uses its index: `10` finds `10.00` (`10,50` with a decimal comma works too), `1` finds `true`, `2026-01-02T10:00` (or the same date-time without seconds) finds that date-time, a uuid matches whatever its case, and a value the column can't hold (`abc` against a number, an invalid date) finds nothing — instead of MySQL reading it as `0`, or an error on Postgres or SQL Server.
