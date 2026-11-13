# State

## URL and session

Sorts, page, per-page, search and filters are kept in the URL query string (bookmarkable, shareable, back/forward works). They're also kept in the session, so a fresh visit with no query string of its own — the user left the table, came back later, or opened the page from a plain link — picks up right where they left it instead of resetting. A URL that carries any of a table's state (a shared link, a bookmark) shows exactly that, without the session filling in the rest; the session only applies to a visit with nothing of that table in the URL. Cleared filters leave the URL, except a filter with a default the user emptied, which stays as an empty value so a reload keeps it empty. The session entry is per Livewire component, so two pages that each declare a `posts()` table don't restore each other's state. It's on by default — turn it off globally with `'persist_state' => false` in `config/datatable.php`, or per table:

```php
$builder->persistState(false);   // ->persistState() enables it again
```

## Several instances of one component

Two instances of one component on a page (`<livewire:posts :category="1" />` and `:category="2"`) would share what they remember — the session state and the column layout. Give each one a key of its own:

```php
$builder->persistKey("category-{$this->category}");
```

## Sorts

A sort the table can't do (a column that is no longer sortable, or any name typed into the URL) is dropped, and the table sorts by its default. `->sort('created_at', 'desc')` takes `asc` or `desc` in any case; anything else throws.

Where each table's state sits in the URL, and how several tables of one component keep theirs apart, is in [Tables](tables.md#multiple-and-named-tables).
