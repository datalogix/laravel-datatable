# Columns

Built-in column types: `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`, `LinkColumn`, `IconColumn`, `ColorColumn`, `FileColumn`, `ProgressColumn`, `RatingColumn`, `RelationColumn`. Every column supports:

```php
use Datalogix\DataTable\Filters\LikeMode;

TextColumn::make('name', label: 'Full name')
    ->sortable()                 // or ->sortable('other_column')
    ->searchable()                // or ->searchable(mode: LikeMode::StartsWith)
    ->filterable()                 // adds a filter fit for the column (see "Filters and search")
    ->formatUsing(fn ($value, $row) => strtoupper($value))
    ->copyable()                   // adds a copy-to-clipboard button next to the value
    ->exportUsing(fn ($value, $row) => $value->format('Y'))   // what goes into an exported file and the clipboard
    ->description('Shown as a tooltip on the header')
    ->truncate(40)                 // cuts long text (clips the markup of a view-based column), the whole of it in a tooltip
    ->nowrap()                     // or ->wrap(): keep the text on one line, or let it break
    ->summarize('sum', 'avg')      // aggregates under the column (see "Summaries")
    ->label('Another label')
    ->hide();                      // or ->show(), ->hidden()/->visible() (a bool or a closure getting the column)
```

A misspelt camelCase method on a column, filter, action or the builder throws (`->sortAble()` is still `sortable()`, PHP method names ignore case; `->perPageOption()` throws). A lowercase name you call sets an HTML attribute of its own — so a lowercase typo (`->sortabel()`) becomes an attribute nobody reads — like `->class('w-10')` or `->title('Total')`. Set any other attribute with `->withAttribute('aria-label', 'Total')`.

Clicking a sortable header sorts by that column alone: ascending, then descending, then back to the table's default (`->sort('created_at', 'desc')` on the builder). Shift-click adds the column to the sorts already there instead, and each sorted header then shows its place among them.

`->copyable()` copies the column's plain export value (the same value `->exportUsing()` would transform, and what ends up in an exported file), not whatever markup the column renders — so it works the same way on a `BadgeColumn` or an `ImageColumn` as it does on plain text.

## Summaries

`->summarize()` shows aggregates under a column — `sum`, `avg`, `min`, `max`, `count` — over every row the table lists with its search and filters, not only the page on screen, all in one query (over the table's own query, so its `select`, `groupBy` or `withCount()` stay as they are). `count` counts the rows that have a value in the column. They're formatted like the column's values (a `NumberColumn`'s locale, decimals and currency, a `DateColumn`'s date format and cast), a count as a plain number; a `DateColumn` only takes `min`, `max` and `count`. The column has to be one of the table's own, not one read through a relation:

```php
NumberColumn::make('total')->currency('BRL')->summarize('sum', 'avg'),
TextColumn::make('id')->summarize('count'),
```

Sums and averages of a column that isn't a `NumberColumn` (a rating, a boolean) are shown as a localized number with up to 2 decimals.

## Column types

A few of the built-in types take their own options:

```php
use Datalogix\DataTable\Columns\ColorColumn;
use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Columns\IconColumn;
use Datalogix\DataTable\Columns\ImageColumn;
use Datalogix\DataTable\Columns\LinkColumn;
use Datalogix\DataTable\Columns\ProgressColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\RelationColumn;

LinkColumn::make('website');                                    // links the value to itself
LinkColumn::make('name')->url(fn ($value, $row) => route('users.show', $row))->target(); // ->target(null) removes it again

IconColumn::make('status')
    ->icons(['open' => 'lock-open', 'closed' => 'lock'])         // or a closure: fn ($value, $row)
    ->colors(['open' => 'text-green-500', 'closed' => 'text-red-500']); // literal CSS classes, unlike BadgeColumn::colors()

ColorColumn::make('color')->withText();                          // shows the raw value next to the swatch (drawn only for a plain color: hex, name, rgb()/hsl()/...)

FileColumn::make('attachment')->disk('s3')->showSize();          // filename and an icon by extension; showSize() adds the size (a disk request per row)

ProgressColumn::make('completion')->max(200)->variant('accent'); // max defaults to 100

RatingColumn::make('score')->max(10);                             // max defaults to 5 stars

RelationColumn::make('tags')->attribute('name')->max(3);        // one badge per tag's name; collapses the rest into "+N"

ImageColumn::make('photo')->disk('s3')->size('h-10 w-10');      // the image's size, as CSS classes (h-16 w-16 by default); a list of paths shows each one
```

The classes given to `IconColumn::colors()` and `ImageColumn::size()` must be written out in full in a file your Tailwind build scans.

`FileColumn` and `ImageColumn` read from the `public` disk unless `->disk()` says otherwise (exports and imports use `local`); a subclass can build the link from the row by overriding `resolveUrl($value, $row)`. `RelationColumn::max()` shows at least one record.

Like `BadgeColumn::colors()`, `IconColumn`'s `icons()`/`colors()` also fall back to a backed enum's own `icon()`/`color()` method when the value is one and no map matches it.

### Dates

`DateColumn` shows dates in the app locale's short format (`02/01/2026` in pt_BR, `01/02/2026` in en), with the time when it is a date-time; `->format('d M Y')` picks one for the column (month and day names in the app's locale), and `date.format`/`date.datetime_format` in the config for every one. `->timezone('America/Sao_Paulo')` (or `date.timezone`) shows date-times in that timezone — a date is never shifted, so it can't land on another day. Whether a value is a date or a date-time comes from the model's cast (`date` or `datetime`), or from the value itself (`2026-01-01` is a date); `->date()`/`->dateTime()` say it outright. A date-time at midnight is still a date-time; MySQL's zero date shows empty, and a Unix timestamp (a number, or a string of digits) is read as a date-time. Exports use the same date and timezone, as `Y-m-d`/`Y-m-d H:i:s`; booleans export as `1`/`0`.

### Numbers

`NumberColumn` shows text it is given as it is (`->formatUsing(fn ($value) => 'R$ '.$value)`, or a value like `N/A`), and exports numbers as numbers, a `DECIMAL` too, unless a float would round it: then the exact text goes into the file.

`NumberColumn` formats for the app's locale through PHP's `intl` extension (`->decimals(2)`, `->currency('BRL')`, `->prefix()`/`->suffix()`): `1.234,5` in `pt_BR`, `1,234.5` in `en`. Set `number.decimal_separator`/`number.thousands_separator` in the config to use other separators whatever the locale. Without `intl` it still works, with plain `number_format()` (`.` and `,` unless the config says otherwise), and a currency shows as its code (`BRL 1,234.50`). Numbers round half up (`2.5` is `3`), with `intl` or without it. A number longer than a float holds (an 18-digit id) shows every digit, and a value that rounds to zero never shows as `-0`.

### Relations

A column can read through relations with a dotted name — `TextColumn::make('author.name')`, `'author.company.name'`, or `'tags.*.name'` for every tag. The relations are eager loaded with the rows (no query per row), `->searchable()` and `->filterable()` match through them (`whereHas`), and `->sortable()` orders by a subquery on the related value — as long as every relation on the way holds a single record (`belongsTo`, `hasOne`...); a `sortable()` or `summarize()` column through a to-many relation throws when the table is built. A `RelationColumn` shows each related record's `->attribute()`.

## Your own columns

A subclass of a built-in column or filter (`class StatusColumn extends BadgeColumn`) keeps rendering with its parent's view; override `defaultView()` to give it one of its own:

```php
protected function defaultView(): ?string
{
    return 'columns.status';
}
```

Any column can also render a view of yours for its cells: `->view('posts.status-cell', fn ($value, $row) => [...])`, the data as an array or a closure. Override its `defaultFilter(string $name): ?Filter` to choose the filter `filterable()` gives it.

## Showing and hiding columns

A "Columns" submenu in the settings (cog) menu — alongside Import and Export — lets users show/hide columns (their choice is remembered in the browser; `->hide()` sets a column's initial state). Each column header also gets its own hide button, next to the pin/drag/resize controls, so a column can be hidden right from the table without opening the menu. Hiding a column also hides its filter (and clears it, so a filter can't keep narrowing the table without being visible); once no filter is left on screen, the filter row disappears too. It's off by default — turn it on globally with `'column_toggle' => true` in `config/datatable.php`, or per table:

```php
$builder->columnToggle();   // ->columnToggle(false) disables it again
```

Showing, hiding, reordering, resizing and pinning columns are done by the table of tallkit (`<tk:table>`); the data table decides which of them are on, what each column can do, and hands that to the table (see [tallkit's table docs](https://github.com/datalogix/tallkit/blob/main/docs/table.md#columns-the-user-controls) for the props and the events).

## Reordering columns

Columns can also be reordered by dragging: each column header gets a grip handle on its right, and only the handle starts a drag (clicking the title still sorts). While you drag, the cells of every row move along with the header and the whole column is highlighted (the slide is skipped for users who prefer reduced motion). The order is remembered in the browser (`localStorage`, one entry per table) and restored on the next visit. It's off by default — turn it on globally with `'column_draggable' => true` in `config/datatable.php`, or per table:

```php
$builder->columnDraggable();   // ->columnDraggable(false) disables it again
```

A column hidden through the "Columns" menu doesn't take part in the reordering: it keeps its slot, and when it is shown again it reappears where it was. The expand, select-all and actions columns always stay in place. Reordering relies on Livewire 4's bundled `x-sort` plugin.

## Resizing columns

Columns can be resized too: drag the right edge of a column header to change its width, or double-click that edge to fit the column to its content. A column can't be made narrower than its widest content (the header and the rows on screen, never under 80px), so nothing gets cut off — except for long text: that minimum stops at 400px, so a column of long descriptions can still be narrowed (its text is cut off), while a double click still fits it to the whole text. The widths are remembered in the browser (`localStorage`, one entry per table) and restored on the next visit. It's off by default — turn it on globally with `'column_resizable' => true` in `config/datatable.php`, or per table:

```php
$builder->columnResizable();                      // ->columnResizable(false) disables it again
$builder->columnMaxMinWidth(300);                 // a different ceiling for the minimum; 0 or null removes it
```

The ceiling for the minimum (400px) is also set globally with `'column_max_min_width'` in `config/datatable.php` (`null` removes it).

The table keeps filling its container: the last visible column takes whatever room the others leave, so widening a column takes room from that one first, and once it is down to its own minimum (or when you widen the last column itself) the table scrolls horizontally. Making the last column narrower has no visible effect while there is room left to fill. The minimum follows the rows on screen (it is measured again after every update): a column is never shown narrower than its content needs, and goes back to the width you gave it on rows that need less, so the saved width is never rewritten by what happens to be on the page. It works together with reordering and hiding: each width stays with its column.

With column show/hide, reordering, resizing or pinning on, a "Reset columns" item in the settings menu puts the shown/hidden columns, the order, the widths and the pins back to what the code declares.

## Per-column settings

The table's `columnDraggable()` and `columnResizable()` (and their config values) are only the default: each column can decide for itself, and its own setting wins whichever way the table is set.

```php
TextColumn::make('id')->draggable(false);      // no grip: it can't be dragged, and stays in its slot
TextColumn::make('email')->resizable(false);   // no resize handle: it is as wide as its content
TextColumn::make('name')->resizable();         // resizable even where the table isn't (->draggable() works the same way)
```

A column that can't be dragged is anchored to the slot it was declared in: it has no grip and it never moves. The other columns can't be dropped onto it, but they can be dragged past it: with `A`, a locked `B` and `C`, dragging `A` over `C` swaps them (`C`, `B`, `A`) and `B` stays where it is (an order saved in the browser before the column was locked can't move it either). Dragging needs at least two columns that can be dragged. A column that can't be resized has no handle and always takes the width of its content, whatever is done to the other columns.

## Pinning columns

Any column can also be pinned, the way the actions column is: it stays in view, at the left edge, while the table scrolls horizontally. Mark a column as sticky to start it pinned, and let the user pin and unpin columns with a pin button on each header (it's off by default, like resizing):

```php
TextColumn::make('id')->sticky();               // starts pinned
$builder->columnPinnable();                     // a pin button on every header; ->columnPinnable(false) removes it
TextColumn::make('email')->pinnable(false);     // ...except this one (->pinnable() turns it on for a single column)
```

```php
// config/datatable.php
'column_pinnable' => true,
```

With several pinned columns, each one stops right after the pinned columns before it. A pinned column keeps the slot it has: the other columns can be dragged past it, and it can't be dragged itself until it is unpinned (a sticky column can be dragged as soon as the user can unpin it). The pins are remembered in the browser with the order and the widths, and "Reset columns" puts them back to the columns marked sticky.

The actions column, when a table has one, stays pinned to the right edge while the table scrolls horizontally. It is not a data column: it takes no part in reordering, resizing or the show/hide menu.
