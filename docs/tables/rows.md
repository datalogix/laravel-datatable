# Rows and expansion

What a table does with each row: its HTML attributes, a click that opens a page, the key it is known by, and a panel that opens under it.

## Example

A button on each row opens a panel under it with more about the post, built only for the rows opened.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            BadgeColumn::make('status'),
            DateColumn::make('published_at', label: 'Published')->since(),
        )
        ->expandable(fn (Post $post) => "Written by {$post->author->name}, read {$post->views} times, rated {$post->rating} of 5.")
        ->perPage(5);
}
```

## Row attributes

`rowAttributes()` adds HTML attributes to each row's `<tr>`, worked out from its record: a class for an overdue post, a `data-*` attribute for your own script.

```php
$builder->rowAttributes(fn (Post $post) => [
    'class' => $post->isOverdue() ? 'bg-red-50' : null,
    'data-status' => $post->status,
]);
```

It also takes a fixed array, the same for every row. A `null` value leaves its attribute out. Write classes as whole literal strings, for Tailwind to find them.

## Clickable rows

`recordUrl()` makes a click anywhere on a row open a page, such as the record's own:

```php
$builder->recordUrl(fn (Post $post) => route('posts.show', $post));
```

How a click behaves:

- a click on a link, a button, a field or the row's selection checkbox still does its own thing, not the row's; mark anything else that shouldn't open the row with `data-row-click="off"`;
- a Ctrl/Cmd click opens the row in a new tab; `recordUrl(..., newTab: true)` always does;
- a URL that isn't relative or of a scheme in tallkit's `url.allowed_schemes` (`http(s)`, `mailto` and `tel` by default), or `null`, leaves that row unclickable (tallkit's `safeHref()`). Action and `LinkColumn` URLs follow the same rule.

## Row keys

The table tells rows apart by their primary key: it's what the row's checkbox, its actions and its expansion send back to the server. `->recordKeyName('uuid')` uses another attribute instead, one that is just as unique.

## Row expansion

`expandable()` adds a button to each row that opens a panel under it, with more about the record:

```php
$builder->expandable(fn (Post $post) => view('posts.expanded-row', ['post' => $post]));
```

The closure gets the row's record and returns a view, an `Htmlable`, or a string, which is escaped.

The panel is only built for rows the user opened, so a heavy one doesn't slow down every page. An open row stays open across searches, sorting and paging. Up to 100 rows of a table stay open; opening one more closes the one opened first.
