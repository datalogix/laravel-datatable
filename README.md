# Laravel Datatable

[![Latest Stable Version](https://poser.pugx.org/datalogix/laravel-datatable/version)](https://packagist.org/packages/datalogix/laravel-datatable)
[![Total Downloads](https://poser.pugx.org/datalogix/laravel-datatable/downloads)](https://packagist.org/packages/datalogix/laravel-datatable)
[![datalogix](https://github.com/datalogix/laravel-datatable/actions/workflows/datalogix.yml/badge.svg)](https://github.com/datalogix/laravel-datatable/actions/workflows/datalogix.yml)
[![codecov](https://codecov.io/gh/datalogix/laravel-datatable/branch/main/graph/badge.svg)](https://codecov.io/gh/datalogix/laravel-datatable)
[![License](https://poser.pugx.org/datalogix/laravel-datatable/license)](https://packagist.org/packages/datalogix/laravel-datatable)

> Laravel Datatable is a package to build dynamic tables with search, filters, sorting, pagination, and row actions in a simple interface.

## Requirements

- PHP ^8.2
- Laravel 12.14+ or 13
- [Livewire](https://livewire.laravel.com/) ^4.4.8
- [Tallkit](https://github.com/datalogix/tallkit) ^0.2, which provides the `tk:` Blade components the bundled views are built with (`<tk:table.*>`, `<tk:input>`, `<tk:select>`, `<tk:button>`, `<tk:avatar.profile>`, `<tk:badge>`, ...). It is installed together with this package; the column drag and resize handles need the `handle` slot of `<tk:table.column>` that it added in 0.2.
- Tailwind CSS 4, which tallkit is styled with

Export and import also need [`league/csv`](https://github.com/thephpleague/csv) and/or [`openspout/openspout`](https://github.com/openspout/openspout), and Scout search [`laravel/scout`](https://laravel.com/docs/scout) (see [Export and import](docs/export-import.md) and [Filters and search](docs/filters-and-search.md)). The `intl` extension formats numbers for the app's locale.

## Installation

You can install the package via composer:

```bash
composer require datalogix/laravel-datatable
```

The tables are built from tallkit's components, so include tallkit's assets in your app as its README describes. Your Tailwind build must also see the classes this package's views and columns use (tallkit's stylesheet only scans tallkit's own views), so add its paths to your CSS entry (`resources/css/app.css`; the paths are relative to it), next to tallkit's:

```css
@source '../../vendor/datalogix/laravel-datatable/resources/views';
@source '../../vendor/datalogix/laravel-datatable/src';
```

Classes you pass yourself (`IconColumn::colors()`, `ImageColumn::size()`, `->class()`) must be written out in full in a file your Tailwind build scans.

Optionally publish the config file:

```bash
php artisan vendor:publish --tag=datatable-config
```

To change how the table looks, publish the views to `resources/views/vendor/datatable` and edit them there:

```bash
php artisan vendor:publish --tag=datatable-views
```

The package comes with pt_BR translations. Override any text in your app's own `lang/{locale}.json`, or publish the package's files to `lang/vendor/datatable` and edit them there:

```bash
php artisan vendor:publish --tag=datatable-lang
```

## Usage

Add `InteractsWithDataTable` to a class-based Livewire component (`php artisan make:livewire PostsTable --class`) and expose a method that builds and returns a `DataTableBuilder`. The method's name becomes the table's key, which the Blade views use to call back into the component (search, sort, pagination, actions, ...), so keep it defined as a regular named, public method rather than a closure, and declare its `DataTableBuilder` return type: the key arrives from the browser, so only a method declaring that type is ever called through it:

```php
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Illuminate\Support\Collection;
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

    public function deleteSelectedPosts(Collection $posts): void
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

The example assumes a `Post` model with `title` and `status` columns, a `posts.edit` route and a `PostPolicy` with a `delete` ability (without it, Delete isn't shown and the bulk action is refused). Render it in the component's view with the `<x-datatable>` component:

```blade
<x-datatable :builder="$this->table()" />
```

The method called through `call()` is public, so the browser can reach it directly: check permissions inside it too, as above (see [Actions](docs/actions.md)).

## Documentation

- [Tables](docs/tables.md): building the table, slots and attributes, pagination and appearance, row expansion, several tables per component, what the trait adds to your component
- [Columns](docs/columns.md): column types and options, summaries, showing, reordering, resizing and pinning columns
- [Filters and search](docs/filters-and-search.md): filters, search, Scout, exact and `like` matching
- [Actions](docs/actions.md): row and bulk actions, permissions, confirmations
- [State](docs/state.md): the URL and the session
- [Export and import](docs/export-import.md): CSV and XLSX, import fields and upserts, downloads, events
- [Queues](docs/queues.md): background exports and imports, the queue and cache setup, cleaning up files

## Testing

```bash
composer install && npm ci
composer test     # PHPUnit
composer lint     # Pint (PHP and Blade) and PHPStan
composer format   # Pint, fixing
```

`npm ci` installs Prettier and its plugins, which Pint uses for the Blade views.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

The MIT License (MIT). See [LICENSE](LICENSE).
