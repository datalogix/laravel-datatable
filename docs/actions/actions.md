# Row actions

Buttons on each row and on a selection of rows: links, routes and component methods, with confirmations and per-row permissions.

## Example

A row action whose label follows the row, and a bulk action that asks first: select rows with the checkboxes.

```php live
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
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
        ->action(
            Action::make('feature')
                ->call('toggleFeatured')
                ->label(fn (Post $post) => $post->featured ? 'Unfeature' : 'Feature')
                ->icon(fn (Post $post) => $post->featured ? 'star-off' : 'star'),
        )
        ->bulkAction(BulkAction::make('archive', icon: 'archive')->call('archive')->confirm('Archive the selected posts?'))
        ->perPage(5);
}

public function toggleFeatured(Post $post): void
{
    $post->update(['featured' => ! $post->featured]);
}

public function archive(Enumerable $posts): void
{
    $posts->each->update(['status' => 'archived']);
}
```

## Row actions and bulk actions

A table has two kinds of actions:

- **Row actions** (`Action`) are buttons in a column at the end of each row. They act on that one row: open its page, edit it, delete it, publish it.
- **Bulk actions** (`BulkAction`) act on several rows at once. As soon as a table has a bulk action, each row gets a checkbox; selecting rows shows a bar above them with a button per bulk action.

Both are added to the builder, in the order they are shown:

```php
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;

$builder
    ->action(Action::edit()->route('posts.edit'), Action::delete()->call('deletePost'))
    ->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'));
```

`make()` takes a name, and optionally a label and an icon: `Action::make('publish', label: 'Publish now', icon: 'send')`. Without a label, one is made from the name (`mark_as_read` is "Mark As Read"). The name is how the button finds its action on the server, so two row actions (or two bulk actions) of one table can't share a name: adding a second one throws.
Bulk actions take the same settings, and have more of their own: see [Bulk actions](bulk-actions.md).

## What an action does

An action does exactly one thing, given by one of the four methods below. Setting one replaces the one set before (`->route(...)->call(...)` only calls). An action with none of them is a mistake in the table: it throws while `app.debug` is on, and isn't shown otherwise.

`route()` and `url()` exist on row actions only; a bulk action uses `call()` or `handleUsing()`.

### route()

Links to a named route. Use it for pages: show, edit, a report about the row.

By default the row itself is the route's parameter, so route model binding gets the model:

```php
Action::make('edit', icon: 'pencil')->route('posts.edit'); // route('posts.edit', $post)
```

When the route needs other parameters, give them as an array. A string value that names an attribute of the row is read from the row, a dotted one through its relations; any other value goes to the route as it is:

```php
Action::make('show', icon: 'eye')
    ->route('teams.posts.show', ['team' => 'team_id', 'post' => 'id']);

Action::make('author')
    ->route('users.show', ['user' => 'author.id']);
```

Or compute them with a closure, which gets the row and the action:

```php
Action::make('preview')->route('posts.preview', fn (Post $post) => ['post' => $post->slug]);
```

The route name itself can also be a closure returning the whole URL: `->route(fn (Post $post) => ...)`.

On a given row, the action isn't shown when an attribute its parameters name is empty there (a post without an author has no "author" link). A parameter read through a relation (`'author.id'`) loads that relation when the rows didn't: eager load it (see [Closures and performance](#closures-and-performance)) to avoid a query per row.

A route name that isn't registered is a mistake in the table: it throws while `app.debug` is on, and hides the action otherwise.

### url()

Links to any URL, not a named route: another site, a file, a URL with a query string. Give a string, or a closure that gets the row and the action:

```php
Action::make('docs')->url('https://example.com/docs');
Action::make('download', icon: 'download')->url(fn (Post $post) => $post->pdf_url);
```

When the closure returns nothing, or the URL has a scheme tallkit doesn't allow (such as `javascript:`), the action is left out of that row rather than showing a button that goes nowhere or runs a script.

To open a link in a new tab, set the attribute: `->withAttribute('target', '_blank')`.

### call()

Calls a public method of your Livewire component with the row. Use it for anything that changes data and should live with the rest of the component's code:

```php
Action::make('publish')->call('publish');

public function publish(Post $post): void
{
    $post->update(['status' => 'published']);
}
```

The method gets the row as its only argument. To pass something else, give the arguments: an array (the method then gets those, not the row), or a closure that gets the row, the action and the component and returns them:

```php
Action::make('archive')->call('setStatus', fn (Post $post) => [$post, 'archived']);
```

Before the method runs, the package finds the row again in the table's own query, so a row outside the table's scope (or deleted since the page was rendered) answers 404, and it checks `visible()` and `authorize()` (see [Visibility and permissions](#visibility-and-permissions)).

**The method is public, though.** Livewire lets the browser call any public method of a component directly (`$wire.publish(42)`), skipping `visible()`, `authorize()`, `confirm()` and the table's query. Check the permission and the record's scope inside the method as well, or use `handleUsing()`.

### handleUsing()

Runs a closure on the server. The closure gets the row, the action and the component:

```php
Action::make('archive')->handleUsing(fn (Post $post) => $post->update(['status' => 'archived']));

Action::make('notify')->handleUsing(function (Post $post, Action $action, $component) {
    $post->author->notify(new PostReviewed($post));
    $component->dispatch('notified');
});
```

Use it for short actions, and when the code must not be reachable from the browser: unlike a `call()` method, the closure lives in the table definition, so the only way to run it is through the table, with its `visible()`, `authorize()` and query checks.

## Ready-made actions

These come with their name, icon and variant; give them what they do:

| Action | Name | Icon | Variant | Asks first |
|---|---|---|---|---|
| `Action::show()` | `show` | `eye` | `filled` | no |
| `Action::edit()` | `edit` | `pencil` | `info` | no |
| `Action::delete()` | `delete` | `trash` | `danger` | "This action can't be undone." |
| `BulkAction::delete()` | `delete` (label "Delete selected") | `trash` | `danger` | "This action can't be undone." |

```php
$builder->action(
    Action::show()->route('posts.show'),
    Action::edit()->route('posts.edit'),
    Action::delete()->call('deletePost'),
);
```

Every setting can be changed afterwards: `Action::delete()->confirm(null)` deletes without asking, `Action::edit()->label('Change')` renames it.

## Label, icon and variant

- `label(string|Closure)`: the button's text. A closure gets the row and the action, so the label can follow the row ("Publish" or "Unpublish"). When the closure returns nothing, the label the action was made with is used.
- `icon(string|Closure|null)`: the button's icon, by name. A closure gets the row and the action; returning nothing shows no icon.
- `variant(?string)`: the tallkit button variant (`danger`, `info`, `filled`...). `danger` also gives the confirmation a danger look; `isDanger()` tells whether an action has it.
- `attributes([...])` / `withAttribute($name, $value)`: any other HTML attribute of the button.

```php
Action::make('feature')
    ->call('toggleFeatured')
    ->label(fn (Post $post) => $post->featured ? 'Unfeature' : 'Feature')
    ->icon(fn (Post $post) => $post->featured ? 'star-off' : 'star');
```

Per-row labels and icons are for row actions: a bulk action's `label()` and `icon()` take a string.

## Confirmations

`confirm()` makes an action ask before it runs (or, for a link, before it follows it):

```php
Action::make('archive')->call('archive')->confirm('Archive this post?');
Action::make('archive')->call('archive')->confirm(fn (Post $post) => "Archive \"{$post->title}\"?");
BulkAction::make('archive')->call('archive')->confirm('Archive the selected posts?');
```

A fixed message goes through the translations (`__()`); a message from a closure is shown as it is, so translate it yourself if needed. A closure gets the row and the action on a row action, the selected records and the action on a bulk action. `confirm(null)`, or a closure returning nothing, doesn't ask.

How the question is shown:

- The question goes through tallkit's confirmation dialog. A row action passes it to its button or menu item as tallkit's `confirm`, which runs the action or follows the link only once confirmed; a bulk action asks through `tallkit.confirm()` in the browser.
- The dialog is rendered by `tk:html`. A layout without `tk:html` renders it with `<tk:confirm />`; without either, the browser's own `confirm()` asks.
- An action whose variant is `danger` gets a danger-looking dialog.
- A bulk action with a fixed message (or none) asks right away. With a `confirm()` closure, or an `authorize()` closure, it first asks the server for the message with the selection, so the closure can name what was selected ("Delete 12 posts?") and a refused selection answers 403 before the question.
- A link action, once confirmed, opens where the link would have: in a new tab with `target="_blank"`, and with a full page load for another site or a file.

## Visibility and permissions

Two different things decide whether a user can use an action:

**`visible()` / `hidden()`** decide whether the action is shown, for display reasons ("Publish" only on drafts). They take a boolean or a closure. On a row action the closure gets the row and the action; on a bulk action, only the action (it has no single row). The server checks it too: running a hidden row action (`runDataTableAction()`) or bulk action (`runDataTableBulkAction()`) answers 403.

```php
Action::make('publish')->call('publish')->visible(fn (Post $post) => $post->status === 'draft');
BulkAction::make('purge')->call('purge')->hidden(fn () => ! auth()->user()->isAdmin());
```

**`authorize()`** is for permissions. Its closure gets the row (`Action`) or the selected records (`BulkAction`), and the action. On the server, before the action runs, a closure that returns false makes `runDataTableAction()` / `runDataTableBulkAction()` answer 403. A row action it denies is also hidden on that row; a bulk action is still shown, and refused when run.

```php
Action::delete()->call('deletePost')->authorize(fn (Post $post) => Gate::allows('delete', $post));
BulkAction::delete()->call('deleteSelectedPosts')
    ->authorize(fn ($posts) => $posts->every(fn (Post $post) => Gate::allows('delete', $post)));
```

Both are checked only when the action is run through the table. A method named in `call()` is public, so the browser can call it directly (`$wire.deletePost(42)`), skipping `authorize()`, `visible()`, `confirm()` and the table's query. Check the permission and the record's scope inside it as well, or use `handleUsing()`, which the browser can't reach:

```php
public function deletePost(Post $post): void
{
    $this->authorize('delete', $post);

    $post->delete();
}
```

## Inline or in a menu

Row actions are shown inline, as buttons side by side. `->actionsAsDropdown()` on the builder puts a row's actions in a menu once it has 3 or more visible ones; give a threshold to change that number (`->actionsAsDropdown(threshold: 1)` always uses a menu). `->actionsInline()` goes back to buttons.

```php
$builder->actionsAsDropdown(threshold: 2);
```

The count is per row: a row where some actions are hidden may show buttons while another shows a menu.

## Closures and performance

What a closure gets depends on where it is:

| Closure | Arguments |
|---|---|
| Row action: `label()`, `icon()`, `url()`, `route()` parameters, `visible()`, `hidden()`, `confirm()`, `authorize()` | `($row, $action)` |
| Row action: `handleUsing()`, `call()` arguments | `($row, $action, $component)` |
| Bulk action: `confirm()`, `authorize()` | `($records, $action)` |
| Bulk action: `handleUsing()`, `call()` arguments | `($records, $action, $component)` |
| Bulk action: `visible()`, `hidden()` | `($action)` |
| Column closures (`formatUsing()`, `LinkColumn::url()`...) | `($value, $row)`, see [Columns](../columns/columns.md) |

Row action closures (`visible()`, `authorize()`, `route()`, `url()`, `label()`, `icon()`, `confirm()`) run once per row on every render, so keep them cheap: a policy that queries the database runs that query for every row. Load what they need with the rows instead:

```php
$builder->modifyQueryUsing(fn ($query) => $query->with('author'));
```

A bulk action's `visible()` closure runs on every render too.

## Your own actions

Like a column, an action subclass can set itself up in `configure()`, which `make()` calls:

```php
use Datalogix\DataTable\Actions\Action;

class PublishAction extends Action
{
    protected function configure(): static
    {
        return $this
            ->icon('send')
            ->variant('info')
            ->call('publish')
            ->visible(fn (Post $post) => $post->status === 'draft')
            ->confirm('Publish this post?');
    }
}

$builder->action(PublishAction::make('publish'));
```
