# Bulk actions

Buttons that act on the rows the user selected, up to every row the table lists.

## Example

Select posts with the checkboxes, or every post across the pages, and feature or unfeature them at once; the selection stays for the next action.

```php live
use App\Models\Post;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Support\Enumerable;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            BadgeColumn::make('status'),
            BooleanColumn::make('featured'),
        )
        ->bulkAction(
            BulkAction::make('feature', icon: 'star')->call('feature')->keepSelection(),
            BulkAction::make('unfeature', icon: 'star-off')->call('unfeature')->keepSelection(),
        )
        ->perPage(5);
}

public function feature(Enumerable $posts): void
{
    $posts->each->update(['featured' => true]);
}

public function unfeature(Enumerable $posts): void
{
    $posts->each->update(['featured' => false]);
}
```

## Running on the selection

A bulk action is set up like a row action, with `call()` or `handleUsing()`, a label, an icon, `confirm()`, `visible()` and `authorize()` (see [Row actions](actions.md)).

A bulk action runs on the rows the user selected:

```php
use Datalogix\DataTable\Actions\BulkAction;
use Illuminate\Support\Enumerable;

$builder->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'));

public function deleteSelectedPosts(Enumerable $posts): void
{
    $posts->each->delete();
}
```

**What the method receives.** The selected records, found again in the table's own query (with the relations its columns read), as a collection:

- a `Collection` of the selected rows;
- for "select all" on a table without a selection limit (`maxSelection(null)`), a `LazyCollection` that reads them a chunk at a time, by key rather than in the table's order, and again each time it is gone through.

The `authorize()` and `confirm()` closures get the same. Type-hint `Illuminate\Support\Enumerable` to take both. Selected rows that no longer exist are left out; when none is left, the call answers 404.

**Selection limit.** A bulk action or a selected-rows export takes at most 1000 records at once: `'max_selection'` in the config, or `->maxSelection(...)` per table, `null` for no limit. A bigger selection is refused with a 422, never trimmed, so an action never runs on part of what the user selected.

**Select all.** Once every row of the page is selected and more rows match, the bulk bar offers to select all of them: the bulk action then gets every record the table lists with its current search and filters, across all pages. When more rows match than the selection limit allows, the bar says so instead of offering it. A table with [`simplePagination()`](../tables/tables.md#big-tables) doesn't know how many rows match, so it never offers it.

**Export selected.** On an exportable table the bar also has an "Export selected" button. It opens the export modal (format, columns and separator as usual) for the selected rows, or with "select all" for everything the table lists. The bar only exists on a table with a visible bulk action. See [Export selected](../export-and-import/export.md#export-selected).

**After the action.** By default a bulk action clears the selection once it ran. `->keepSelection()` leaves the rows selected, for another action on them.

**Hiding.** A bulk action can be hidden like a row action (`->visible()` / `->hidden()`, a closure gets the action). When none of a table's bulk actions is visible, the table shows no checkboxes.
