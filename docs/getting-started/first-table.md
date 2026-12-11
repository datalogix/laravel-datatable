# A first table

A Livewire component with one table: columns, row actions, a bulk action, and the rules that come from how the table talks back to the component.

## Before you start

The example assumes:

- the package is installed and its styles are set up (see [Installation](installation.md));
- a `Post` model with `title`, `status` and `created_at` columns;
- a `posts.edit` route that takes a post;
- a `PostPolicy` with a `delete` ability.

## The component

Create a class-based Livewire component:

```bash
php artisan make:livewire PostsTable --class
```

Add the `InteractsWithDataTable` trait to it and give it a public method that returns a `DataTableBuilder`:

```php
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class PostsTable extends Component
{
    use InteractsWithDataTable;

    public function table(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(TextColumn::make('title')->sortable()->searchable())
            ->column(BadgeColumn::make('status')->colors(['draft' => 'gray', 'published' => 'green']))
            ->column(DateColumn::make('created_at')->sortable())
            ->action(Action::edit()->route('posts.edit'))
            ->action(Action::delete()->call('deletePost')->authorize(fn (Post $post) => Gate::allows('delete', $post)))
            ->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'));
    }

    public function deletePost(Post $post): void
    {
        $this->authorize('delete', $post);

        $post->delete();
    }

    public function deleteSelectedPosts(Enumerable $posts): void
    {
        $posts->each(fn (Post $post) => $this->authorize('delete', $post));

        $posts->each->delete();
    }

    public function render()
    {
        return view('livewire.posts-table');
    }
}
```

## The view

Render the table in the component's view, `resources/views/livewire/posts-table.blade.php`:

```blade
<div>
    <x-datatable :builder="$this->table()" />
</div>
```

Then use the component in a page like any other Livewire component (`<livewire:posts-table />`, or a full-page route).

## What each part does

- `for(Post::class)` says where the rows come from: every post. It also takes a query, such as `Post::where('team_id', ...)` (see [The query](../tables/tables.md#the-query)).
- `column()` adds the columns, in order. `TextColumn` shows the value as text; `sortable()` makes its header sort the table and `searchable()` puts the column in the search box's reach. `BadgeColumn` shows each status as a colored badge, and `DateColumn` formats a date. See [Columns](../columns/columns.md).
- `action()` adds a button to each row. `Action::edit()->route('posts.edit')` links to the post's edit page; `Action::delete()` asks for confirmation, then calls the component's `deletePost()` with the row's post. Its `authorize()` hides it on the rows the user may not delete. See [Actions](../actions/actions.md).
- `bulkAction()` adds a checkbox to each row and, once some are ticked, a "Delete selected" button that calls `deleteSelectedPosts()` with the selected posts (`Enumerable` takes both the collection it usually gets and the lazy one of a "select all" without a selection limit).

The table also gets, with no extra code: pagination (15 rows a page), a search box (since a column is searchable), sorting by the sortable headers, and its state kept in the URL (see [State](../tables/state.md)).

Without the `PostPolicy`, Delete isn't shown and the bulk action is refused, since nothing allows the `delete` ability.

## Rules to keep in mind

A few rules come from how the table talks back to the component: on every click, the browser sends the table's key to the server, and the server builds the table again from that key.

- **The method's name is the table's key.** The browser sends it back to search, sort, paginate and run actions, so the method must be a regular, named, public method, not a closure.
- **Declare the `DataTableBuilder` return type.** The key comes from the browser, so only a method declaring that type is ever called through it.
- **The builder is rebuilt on every request.** Keep it as configuration; state belongs in the component's properties.
- **Check permissions in methods reached through `call()`.** They are public Livewire methods, so the browser can call them directly, without the table: check the permission inside them too, as `deletePost()` and `deleteSelectedPosts()` do above. See [Actions](../actions/actions.md).

Next: the [Tables](../tables/tables.md) and [Columns](../columns/columns.md) guides.
