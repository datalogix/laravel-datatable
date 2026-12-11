# Search

Search looks for text across the searchable columns, through the database or Laravel Scout.

## Example

The search box looks in the title and, through the relation, in the author's name: type a subject or a name.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable(),
            TextColumn::make('author.name', label: 'Author')->searchable(),
            BadgeColumn::make('status'),
        )
        ->perPage(5);
}
```

## How search works

When a table has something to search, a search box is shown above it. A row matches when any of the searched columns matches what was typed. The table reloads 300 ms after the user stops typing, and the term is cut to 255 characters (`'max_search_length'` in the config, `null` for no limit; the box doesn't let the user type more).

## Searchable columns

By default, the search runs over every column marked `->searchable()`, with a "contains" match:

```php
TextColumn::make('title')->searchable();
TextColumn::make('code')->searchable(mode: 'startsWith');
TextColumn::make('author.name')->searchable();      // a row matches when its author's name does
TextColumn::make('full_name')->searchable('last_name'); // searches another column than the one shown
```

The `mode` is one of:

- `LikeMode::Any` (or `true`, or nothing): contains;
- `LikeMode::StartsWith` / `LikeMode::EndsWith` (or `'startsWith'` / `'endsWith'`);
- `false` or `null` (in `searchUsing()`): an exact match, see [Exact match](#exact-match);
- a `FullTextMode` (or `'natural'`, `'boolean'`, `'naturalWithExpansion'`): see [Full text](#full-text).

An unknown mode name throws.

## searchUsing()

`searchUsing()` replaces the searchable columns with a list of its own, for the table as a whole. A plain item is a "contains" match; a key with a value gives the mode:

```php
use Datalogix\DataTable\Filters\FullTextMode;
use Datalogix\DataTable\Filters\LikeMode;

$builder->searchUsing(['title', 'body']);
$builder->searchUsing(['title' => LikeMode::StartsWith, 'code' => false, 'body' => FullTextMode::Boolean]);
```

Use it to search columns that aren't shown, or to keep the search in one place.

## Laravel Scout

`searchUsingScout()` hands the search to [Laravel Scout](https://laravel.com/docs/scout) (installed separately) instead of the database. The table's model must use Scout's `Searchable` trait, otherwise searching throws. The callback, optional, gets Scout's builder:

```php
$builder->searchUsingScout(fn ($scoutBuilder) => $scoutBuilder->where('published', true));
```

The engine returns the keys of its hits; the table keeps those rows in its own query, so its scope and filters still apply.

- **Order.** With no sort to follow (the user's or the table's default), the hits are listed in the order the engine ranked them, best match first. `->searchUsingScout(orderByRelevance: false)` lists them by primary key instead.
- **Number of hits.** Scout search asks the engine for up to 1000 hits (`'scout_limit'` in the config), since engines otherwise return a single page of 20. Call `->take()` in the callback to choose your own.
- The engine is asked once per search term each time the table is built, not again for the count and the summaries.

## Matching

### Like

Text search and filters ("contains", "starts with", "ends with") use a `like`-based match, which ignores case on every database and matches `%` and `_` literally. It goes through Laravel's own `whereLike()`, run as `ILIKE` on Postgres: a plain `LIKE` there would tell "Ada" from "ada". Whether accents are ignored depends on the column's collation.

### Exact match

An exact match (an `InputFilter` with `like(null)`, a search column with a `false` mode) compares by the column's type on every database, and still uses its index: `10` finds `10.00` (`10,50` with a decimal comma works too), `1` finds `true`, `2026-01-02T10:00` (or the same date-time without seconds) finds that date-time, a uuid matches whatever its case, and a value the column can't hold (`abc` against a number, an invalid date) finds nothing, instead of MySQL reading it as `0`, or an error on Postgres or SQL Server. When the column's type can't be read, Postgres and SQL Server compare it as text.

A `SelectFilter` doesn't need this: its values are the options the table declared, compared to the column as they are.

### Full text

A `FullTextMode` (`Natural`, `Boolean`, `NaturalWithExpansion`) on a filter (`->fullText()`) or a search column goes through Laravel's `whereFullText()`: the column needs a full text index, on a database Laravel supports it for.

```php
use Datalogix\DataTable\Filters\FullTextMode;

TextColumn::make('body')->searchable(mode: FullTextMode::Natural);
InputFilter::make('body')->fullText(FullTextMode::Boolean);
```

## Row order

Rows are always ordered by the primary key last, after any sort, so rows that tie on the sorted column keep a stable order between pages (grouped, distinct and union queries are left alone). Turn it off with `->stableSort(false)`.
