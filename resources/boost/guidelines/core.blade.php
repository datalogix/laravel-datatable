## datalogix/laravel-datatable

Server-driven data tables for Livewire 4: a component method returns a `DataTableBuilder`; `<x-datatable>` renders it with tallkit's `tk:` components.

- Use `Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable` and a public method without required parameters that declares the `DataTableBuilder` return type (only those are callable by the table key). Don't declare properties or methods with `DataTable` in their name.
- The builder is rebuilt on every request: keep it pure configuration; make the method `#[Computed]` when building it queries the database, and render it with `:builder="$this->table"`.
- Permissions go in `->authorize()`; a method named in `->call()` is public, so check permissions inside it too, or use `->handleUsing()`.
- Queued exports and imports (`->async()`) rebuild the component: list the properties the query needs with `->withMountState([...])`.
- Classes passed to `IconColumn::colors()` or `ImageColumn::size()` must be literal Tailwind classes.

@verbatim
<code-snippet name="A data table" lang="php">
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(TextColumn::make('title')->sortable()->searchable()->filterable())
        ->column(DateColumn::make('created_at')->sortable())
        ->action(Action::edit()->route('posts.edit'))
        ->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'))
        ->exportable(fn ($config) => $config->except(['secret']));
}
</code-snippet>

<code-snippet name="Rendering it" lang="blade">
<x-datatable :builder="$this->table()" />
</code-snippet>
@endverbatim
