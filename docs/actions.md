# Actions

## Row actions

Row actions link to a named route (the row is its parameter unless told otherwise), any URL, or call a component method. `Action::show()`, `Action::edit()` and `Action::delete()` come with their name, icon and variant; `BulkAction::delete()` too:

```php
use Datalogix\DataTable\Actions\Action;

$builder->action(Action::edit()->route('posts.edit'));

Action::make('show', icon: 'eye')->route('teams.posts.show', ['team' => 'team_id', 'post' => 'id']); // parameters read from the row
Action::make('preview')->route('posts.preview', fn (Post $post) => ['post' => $post->slug]);
Action::make('docs')->url('https://example.com/docs');           // or ->url(fn (Post $post) => ...)
Action::make('archive')->handleUsing(fn (Post $post) => $post->archive());
Action::make('publish')->call('togglePublished')
    ->label(fn (Post $post) => $post->published ? 'Unpublish' : 'Publish')   // label and icon can follow the row
    ->icon(fn (Post $post) => $post->published ? 'eye-off' : 'eye');
```

What an action does is one of `route()`, `url()`, `call()` or `handleUsing()`: the last one set wins. An action with none of them throws while `app.debug` is on, and isn't shown otherwise.

`->variant()` picks the button's tallkit variant (`Action::delete()` is `danger`); `danger` also gives the confirmation question a danger look, and `isDanger()` tells whether an action has it.

`Action::delete()` and `BulkAction::delete()` ask "This action can't be undone." before running (`->confirm(null)` to skip it); a fixed `confirm()` message goes through the translations, one from a closure is shown as it is.

Action closures get the row first (`fn (Post $post, Action $action)`); column closures (`formatUsing()`, `LinkColumn::url()`...) get the value first (`fn ($value, $row)`). A `visible()`/`hidden()` closure gets `($row, $action)` on a row action, `($action)` on a bulk action and `($column)` on a column. A route parameter read through a relation (`['user' => 'author.id']`) loads it when the rows didn't: eager load it to avoid a query per row. A route that doesn't exist throws while `app.debug` is on, and hides the action otherwise. A link action with `confirm()` opens, once confirmed, where the link would: in a new tab for `target('_blank')`, with a full page load for another site or a file. Like a column, an action subclass can set itself up in `configure()`.

Action closures (`visible()`, `authorize()`, `route()`, `confirm()`) run once per row on every render, so keep them cheap: a policy that queries the database runs that query for every row. Load what they need with the rows (`modifyQueryUsing(fn ($query) => $query->with(...))`) instead.

Row actions are shown inline; `->actionsAsDropdown()` on the builder puts them in a menu once a row has 3 or more (`->actionsAsDropdown(threshold: 1)` always, `->actionsInline()` back to inline).

## Permissions

`Action::visible()`/`->hidden()` control whether an action is rendered (`runDataTableAction()` also checks it server-side). For permissions, use `->authorize()`: it gets the row (`Action`) or the selected records (`BulkAction`), hides a row action it denies, and makes `runDataTableAction()`/`runDataTableBulkAction()` answer 403. The method `call()` names is public, though, so the browser can call it directly too (`$wire.deletePost(42)`), skipping `authorize()`, `visible()`, `confirm()` and the table's query: check the permission and the record's scope inside it as well, or use `handleUsing()`, which the browser can't reach:

```php
Action::delete()->call('deletePost')->authorize(fn (Post $post) => Gate::allows('delete', $post));
BulkAction::delete()->call('deleteSelectedPosts')->authorize(fn ($posts) => $posts->every(fn ($post) => Gate::allows('delete', $post)));
```

## Bulk actions

```php
use Datalogix\DataTable\Actions\BulkAction;

$builder->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'));
```

The component method gets the selected records as a collection (`public function deleteSelectedPosts(Enumerable $posts)`): a `Collection`, or, for "select all" on a table without a selection limit (`maxSelection(null)`), a `LazyCollection` that reads them a chunk at a time, by key rather than in the table's order, and again each time it is gone through. The `authorize()` and `confirm()` closures get the same; type-hint `Illuminate\Support\Enumerable` to take both.

A bulk action or a selected-rows export takes at most 1000 records at once (`'max_selection'` in the config, or `->maxSelection(...)` per table, `null` for no limit); a bigger selection is refused with a 422, never trimmed.

Once every row of the page is selected and more rows match, the bulk bar offers to select all of them: the bulk action then gets every record the table lists with its current search and filters, across all pages — as long as they're within that limit. When more rows match than the selection limit allows, the bulk bar says so instead of offering to select them all. On an exportable table the bar also has an "Export selected" button: it opens the export modal (format, columns and separator as usual) for the selected rows, or with "select all" everything the table lists.

A bulk action can be hidden like a row action (`->visible()`/`->hidden()`, a closure gets the action); with none of them visible, the table shows no checkboxes. By default a bulk action clears the selection once it ran: `->keepSelection()` leaves the rows selected for another action.
