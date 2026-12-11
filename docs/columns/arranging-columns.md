# Arranging columns

How users show and hide, reorder, resize and pin the columns of a table, each off until the table or the config turns it on.

## Example

Every column can be hidden, dragged by its grip, resized by its edge and pinned, and the title starts pinned; the settings menu puts them back.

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
            TextColumn::make('title')->sticky(),
            BadgeColumn::make('status'),
            DateColumn::make('published_at', label: 'Published'),
        )
        ->toggleableColumns()
        ->draggableColumns()
        ->resizableColumns()
        ->pinnableColumns()
        ->perPage(5);
}
```

## Showing and hiding columns

With show/hide on, users choose which columns they see:

- A "Columns" submenu in the settings (cog) menu — alongside Import and Export — lists the columns with a switch each.
- Each column header also gets its own hide button, next to the pin/drag/resize controls, so a column can be hidden right from the table without opening the menu.
- Their choice is remembered in the browser; `->hidden()` sets a column's initial state, and `->toggleable(false)` keeps a column out of the menu.
- Hiding a column also hides its filter (and clears it, so a filter can't keep narrowing the table without being visible).
- Once no filter is left on screen, the filter row disappears too.

It's off by default — turn it on globally with `'toggleable_columns' => true` in `config/datatable.php`, or per table:

```php
$builder->toggleableColumns();   // ->toggleableColumns(false) disables it again
```

Showing, hiding, reordering, resizing and pinning columns are done by the table of tallkit (`<tk:table>`); the data table decides which of them are on, what each column can do, and hands that to the table (see [tallkit's table docs](https://github.com/datalogix/tallkit/blob/main/docs/components/table.md#columns-the-user-controls) for the props and the events).

With column show/hide, reordering, resizing or pinning on, a "Reset columns" item in the settings menu puts the shown/hidden columns, the order, the widths and the pins back to what the code declares.

## Reordering columns

With reordering on, users drag columns to put them in the order they want.

- Each column header gets a grip handle on its right, and only the handle starts a drag: clicking the title still sorts.
- While you drag, the cells of every row move along with the header and the whole column is highlighted (the slide is skipped for users who prefer reduced motion).
- The order is remembered in the browser (`localStorage`, one entry per table) and restored on the next visit.

It's off by default — turn it on globally with `'draggable_columns' => true` in `config/datatable.php`, or per table:

```php
$builder->draggableColumns();   // ->draggableColumns(false) disables it again
```

A column hidden through the "Columns" menu doesn't take part in the reordering: it keeps its slot, and when it is shown again it reappears where it was. The expand, select-all and actions columns always stay in place. Reordering relies on Livewire 4's bundled `x-sort` plugin.

## Resizing columns

With resizing on, users drag the right edge of a column header to change its width, or double-click that edge to fit the column to its content.

- A column can't be made narrower than its widest content (the header and the rows on screen, never under 80px), so nothing gets cut off.
- Long text is the exception: that minimum stops at 400px, so a column of long descriptions can still be narrowed (its text is cut off), while a double click still fits it to the whole text.
- The widths are remembered in the browser (`localStorage`, one entry per table) and restored on the next visit.

It's off by default — turn it on globally with `'resizable_columns' => true` in `config/datatable.php`, or per table:

```php
$builder->resizableColumns();                      // ->resizableColumns(false) disables it again
$builder->columnMinWidthCap(300);                 // a different ceiling for the minimum; 0 or null removes it
```

The ceiling for the minimum (400px) is also set globally with `'column_min_width_cap'` in `config/datatable.php` (`null` removes it).

The table keeps filling its container: the last visible column takes whatever room the others leave.

- Widening a column takes room from that one first.
- Once it is down to its own minimum (or when you widen the last column itself), the table scrolls horizontally.
- Making the last column narrower has no visible effect while there is room left to fill.

The minimum follows the rows on screen (it is measured again after every update): a column is never shown narrower than its content needs, and goes back to the width you gave it on rows that need less, so the saved width is never rewritten by what happens to be on the page. It works together with reordering and hiding: each width stays with its column.

## Per-column settings

The table's `draggableColumns()` and `resizableColumns()` (and their config values) are only the default: each column can decide for itself, and its own setting wins whichever way the table is set.

```php
TextColumn::make('id')->draggable(false);      // no grip: it can't be dragged, and stays in its slot
TextColumn::make('email')->resizable(false);   // no resize handle: it is as wide as its content
TextColumn::make('name')->resizable();         // resizable even where the table isn't (->draggable() works the same way)
```

A column that can't be dragged is anchored to the slot it was declared in: it has no grip and it never moves. The other columns can't be dropped onto it, but they can be dragged past it: with `A`, a locked `B` and `C`, dragging `A` over `C` swaps them (`C`, `B`, `A`) and `B` stays where it is (an order saved in the browser before the column was locked can't move it either). Dragging needs at least two columns that can be dragged.

A column that can't be resized has no handle and always takes the width of its content, whatever is done to the other columns.

`pinnable()` and `sticky()` work the same way for pinning: see below.

## Pinning columns

A pinned column stays in view, at the left edge, while the table scrolls horizontally, the way the actions column does at the right edge. Use it for what identifies a row (an id, a name) in a wide table.

- `sticky()` starts a column pinned.
- `pinnableColumns()` on the table gives every header a pin button, to pin and unpin it; it's off by default, like resizing.
- `pinnable()` on a column turns that button on or off for that column alone, whichever way the table is set.

```php
TextColumn::make('id')->sticky();               // starts pinned
$builder->pinnableColumns();                     // a pin button on every header; ->pinnableColumns(false) removes it
TextColumn::make('email')->pinnable(false);     // ...except this one (->pinnable() turns it on for a single column)
```

```php
// config/datatable.php
'pinnable_columns' => true,
```

With several pinned columns, each one stops right after the pinned columns before it. A pinned column keeps the slot it has: the other columns can be dragged past it, and it can't be dragged itself until it is unpinned (a sticky column can be dragged as soon as the user can unpin it). The pins are remembered in the browser with the order and the widths, and "Reset columns" puts them back to the columns marked sticky.

The actions column, when a table has one, stays pinned to the right edge while the table scrolls horizontally. It is not a data column: it takes no part in reordering, resizing or the show/hide menu.
