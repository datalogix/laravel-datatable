# State

Where a table keeps its sorts, page, per-page, search and filters: the URL, the session, and how several tables or instances keep theirs apart.

## What a table remembers

Each table keeps five things about how the user is looking at it:

- its **sorts**, the columns it is sorted by and in which direction;
- the **page** it is on;
- the **per-page** size picked in the footer;
- the **search** typed;
- the value of each **filter**.

A new search, a filter changed or another page size takes the table back to its first page, since the page the user was on belongs to the rows they were looking at before.

They live in the component, in its `$dataTableStates` property, under the table's name (see [Multiple and named tables](tables.md#multiple-and-named-tables)), and are copied to the URL and, by default, to the session. You don't read or write them yourself: the table does, and the [testing helpers](../reference/testing.md) drive them in tests.

What the user does with the columns (their order, widths, which are hidden or pinned) is not part of this state: the browser keeps it, in `localStorage` (see [Arranging columns](../columns/arranging-columns.md)).

## The URL

The state is kept in the URL's query string, so a table can be bookmarked and shared as the user sees it, and the browser's Back and Forward buttons step through what they did. Each field has its own key, with the table's name inside it:

```text
/posts?search[posts]=laravel&filters[posts][status]=published&sort[posts]=title~asc&page[posts]=2&perPage[posts]=25
```

A sort is written as `column~direction`, several of them separated by commas (`sort[posts]=status~asc,title~desc`). A table without a name (`make(name: '')`) uses the keys alone: `?search=laravel&sort=title~asc`.

Only what differs from an empty table goes in the URL: no page for the first page, no key for an empty search. A filter that was cleared leaves the URL too, except a filter with a default value that the user emptied: it stays as an empty value (`filters[posts][status]=`), so a reload keeps it empty instead of bringing the default back.

The URL comes from the browser, so the table only takes what it can use from it: a sort on a column that isn't sortable, a page size it doesn't offer or a search longer than `max_search_length` is dropped or cut, as if it weren't there.

### Two components on one page

The URL keys (`sort`, `page`, `perPage`, `search`, `filters`) are the same for every component. Two components with tables on one page share them, and with them each other's state. Give one of them keys of its own by returning a prefix from `dataTableQueryStringPrefix()`:

```php
class OrdersTable extends Component
{
    use InteractsWithDataTable;

    protected function dataTableQueryStringPrefix(): ?string
    {
        return 'orders_';
    }
}
```

Its tables then use `?orders_sort=...`, `?orders_search=...` and so on. The prefix is read once, as the component mounts: keep it fixed.

## The session

By default the state is also kept in the session, so a user who leaves a table and comes back later (from the menu, a plain link, the next day in the same session) finds it the way they left it instead of reset.

The session only fills in for a visit that brings nothing of the table:

- a visit with no query string of the table's own picks up the sorts, page, per page, search and filters the session remembers;
- a URL that carries any of the table's state (a shared link, a bookmark) shows exactly that, without the session filling in the rest, so a shared link shows everyone the same rows;
- once the table has loaded, what the user does in that browser tab wins: the session is only read when the table first shows.

The session entry is per Livewire component, so two pages that each declare a `posts()` table don't restore each other's state.

### Turning it off

Keeping the state in the session is on by default. Turn it off for every table with `'persist_state' => false` in `config/datatable.php`, or for one table:

```php
$builder->persistState(false);   // ->persistState() enables it again
```

The URL still keeps the state; only the comeback from a plain link is lost.

## Several instances of one component

Two instances of one component on a page (`<livewire:posts :category="1" />` and `:category="2"`) would share what they remember: the state in the session and the column layout in the browser. Give each one a key of its own, built from what tells them apart:

```php
$builder->persistKey("category-{$this->category}");
```

`persistKey()` only separates what is remembered: the two instances still read the same keys of the URL.

## Sorts

A table starts sorted by what `->sort()` declares, its default sort:

```php
$builder->sort('published_at', 'desc')->sort('title');
```

Each call adds a column after the ones already there. The direction is `asc` (the default) or `desc`, in any case; anything else throws. A default sort on a column without `->sortable()` throws too, as soon as the table queries its rows.

Clicking a sortable header replaces that default with the user's sort; how clicks and Shift-clicks change it is in [Columns](../columns/columns.md#querying). The user's sort is kept in the state like the rest, and "Clear filters" puts the default back (see [Clear filters](../filters-and-search/filters.md#clear-filters)).

A sort the table can't do (a column that is no longer sortable since the session saved it, or any name typed into the URL) is dropped, and the table sorts by its default.

Where each table's state sits in the URL, and how several tables of one component keep theirs apart, is in [Tables](tables.md#multiple-and-named-tables).
