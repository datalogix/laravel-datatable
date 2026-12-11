# Recipes

Complete tables for common cases, each one the methods of a Livewire component that uses `InteractsWithDataTable`, ready to adapt.

## A posts admin

The everyday back-office table: a search box, a status filter, edit and delete on each row, and a bulk action to publish the selected posts. Delete asks first and checks the policy, in the action and again in the method the browser could call directly. See [Search](../filters-and-search/search.md), [Filters](../filters-and-search/filters.md#selectfilter), [Row actions](../actions/actions.md) and [Bulk actions](../actions/bulk-actions.md).

```php
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Filters\SelectFilter;
use Illuminate\Support\Enumerable;
use Illuminate\Support\Facades\Gate;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->sortable()->searchable(),
            UserColumn::make('author')->size('sm')->searchable(),
            BadgeColumn::make('status')
                ->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber']),
            DateColumn::make('published_at', label: 'Published')->sortable(),
        )
        ->filter(SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']))
        ->action(
            Action::edit()->route('posts.edit'),
            Action::delete()->call('deletePost')->authorize(fn (Post $post) => Gate::allows('delete', $post)),
        )
        ->bulkAction(
            BulkAction::make('publish', icon: 'check')
                ->call('publishPosts')
                ->confirm('Publish the selected posts?'),
        )
        ->sort('published_at', 'desc');
}

public function deletePost(Post $post): void
{
    $this->authorize('delete', $post);

    $post->delete();
}

public function publishPosts(Enumerable $posts): void
{
    $posts->each(function (Post $post) {
        $this->authorize('update', $post);

        $post->update(['status' => 'published', 'published_at' => $post->published_at ?? now()]);
    });
}
```

## A publishing queue

Row actions that depend on the row: "Publish" only on drafts, "Archive" with a question that names the post, and a bulk action that keeps the selection for the next one. See [Visibility and permissions](../actions/actions.md#visibility-and-permissions) and [Confirmations](../actions/actions.md#confirmations).

```php live
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Support\Enumerable;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable()->truncate(24),
            BadgeColumn::make('status')
                ->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber'])
                ->filterable(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
            DateColumn::make('published_at', label: 'Published')->since(),
        )
        ->action(
            Action::make('publish', icon: 'check')
                ->call('publish')
                ->visible(fn (Post $post) => $post->status === 'draft'),
            Action::make('archive', icon: 'archive')
                ->call('archive')
                ->visible(fn (Post $post) => $post->status !== 'archived')
                ->confirm(fn (Post $post) => "Archive \"{$post->title}\"?"),
        )
        ->bulkAction(BulkAction::make('publish', icon: 'check')->call('publishSelected')->keepSelection())
        ->perPage(5);
}

public function publish(Post $post): void
{
    $post->update(['status' => 'published', 'published_at' => now()]);
}

public function archive(Post $post): void
{
    $post->update(['status' => 'archived']);
}

public function publishSelected(Enumerable $posts): void
{
    $posts->each->update(['status' => 'published', 'published_at' => now()]);
}
```

In a real app, check the user's permission inside `publish()`, `archive()` and `publishSelected()` too: the browser can call them directly.

## Exporting a large table

A table of a team's posts that the user can download as CSV or XLSX: small exports come at once, those of 5,000 rows or more go to the queue, and the job gets the team back to build the same query. Only admins see the export. See [Export](../export-and-import/export.md#setting-it-up) and [Queues](../export-and-import/queues.md).

```php
use App\Models\Post;
use App\Models\Team;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Export\ExportConfiguration;

public Team $team;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::query()->whereBelongsTo($this->team))
        ->column(
            TextColumn::make('title')->sortable()->searchable(),
            BadgeColumn::make('status')->filterable(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
            NumberColumn::make('views')->sortable(),
            DateColumn::make('published_at', label: 'Published')->sortable(),
        )
        ->exportable(fn (ExportConfiguration $config) => $config
            ->chunkSize(1000)
            ->async(5000)
            ->withMountState(['team'])
            ->authorize(fn () => auth()->user()->isAdmin()));
}
```

A queued export needs a running worker, a cache and a disk the worker and the web server share: see [What the queue needs](../export-and-import/queues.md#what-the-queue-needs). With bulk actions on the table, the bulk bar also offers [Export selected](../export-and-import/export.md#export-selected).

## Cells that save

The featured switch and the status select save the post as soon as they change, only for users the policy lets update it; an archived post can't be featured. See [Editable cells](../columns/editable-cells.md).

```php
use App\Models\Post;
use Datalogix\DataTable\Columns\SelectColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Support\Facades\Gate;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->searchable(),
            SelectColumn::make('status')
                ->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived'])
                ->authorize(fn (Post $post, string $status) => Gate::allows('update', $post)),
            ToggleColumn::make('featured')
                ->authorize(fn (Post $post, bool $featured) => Gate::allows('update', $post))
                ->editable(fn (Post $post) => $post->status !== 'archived'),
        );
}
```

A change the closure refuses puts the cell back and shows "You may not make this change." under it. To react to every saved cell, listen to `DataTableCellUpdated` (see [Editable cells](../columns/editable-cells.md)).

## A report with totals

The most read published posts first, compact, with the total and the average of the views over every post the search and filters leave (not only the page), and a panel under each row with the reading figures. See [Summaries](../columns/columns.md#summaries) and [Row expansion](../tables/rows.md#row-expansion).

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::query()->where('status', 'published'))
        ->column(
            TextColumn::make('title')->searchable()->truncate(40),
            NumberColumn::make('views')->decimals(0)->sortable()->summarize('sum', 'avg'),
            RatingColumn::make('rating')->sortable()->summarize('avg'),
            BooleanColumn::make('featured')->filterable()->summarize('sum'),
        )
        ->expandable(fn (Post $post) => "{$post->payload['words']} words, about {$post->payload['minutes']} minutes to read, by {$post->author->name}.")
        ->sort('views', 'desc')
        ->dense()
        ->perPage(5);
}
```

## Two tables on one page

A component with two tables, each with its own search, sort, filters and page, kept apart in the URL by their names. A second component with tables on the same page takes a prefix for its URL keys. See [Multiple and named tables](../tables/tables.md#multiple-and-named-tables) and [Two components on one page](../tables/state.md#two-components-on-one-page).

```php
use App\Models\Post;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function drafts(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'drafts')
        ->for(Post::query()->where('status', 'draft'))
        ->column(
            TextColumn::make('title')->sortable()->searchable(),
            TextColumn::make('author.name', label: 'Author'),
        )
        ->perPage(5);
}

public function popular(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'popular')
        ->for(Post::query()->where('status', 'published'))
        ->column(
            TextColumn::make('title')->searchable(),
            NumberColumn::make('views')->sortable(),
            DateColumn::make('published_at', label: 'Published')->since(),
        )
        ->sort('views', 'desc')
        ->perPage(5);
}

// Only when another component on the page also has tables:
protected function dataTableQueryStringPrefix(): ?string
{
    return 'posts_';
}
```

```blade
<div class="grid gap-8 lg:grid-cols-2">
    <x-datatable :builder="$this->drafts()" />
    <x-datatable :builder="$this->popular()" />
</div>
```

The URL then reads `?posts_search[drafts]=...&posts_page[popular]=2`.
