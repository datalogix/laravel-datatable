# Laravel Datatable

[![Latest Stable Version](https://poser.pugx.org/datalogix/laravel-datatable/version)](https://packagist.org/packages/datalogix/laravel-datatable)
[![Total Downloads](https://poser.pugx.org/datalogix/laravel-datatable/downloads)](https://packagist.org/packages/datalogix/laravel-datatable)
[![tests](https://github.com/datalogix/laravel-datatable/workflows/tests/badge.svg)](https://github.com/datalogix/laravel-datatable/actions)
[![StyleCI](https://github.styleci.io/repos/418647775/shield?style=flat)](https://github.styleci.io/repos/418647775)
[![codecov](https://codecov.io/gh/datalogix/laravel-datatable/branch/main/graph/badge.svg)](https://codecov.io/gh/datalogix/laravel-datatable)
[![License](https://poser.pugx.org/datalogix/laravel-datatable/license)](https://packagist.org/packages/datalogix/laravel-datatable)

> Laravel Datatable is a package to build dynamic tables with search, filters, sorting, pagination, and row actions in a simple interface.

## Requirements

- PHP ^8.2
- Laravel 11, 12 or 13
- [Livewire](https://livewire.laravel.com/) ^3.4 or ^4.0
- A `tk:` Blade component library registered in the host application (e.g. Tallkit), since the bundled views (`<tk:table.*>`, `<tk:input>`, `<tk:select>`, `<tk:button>`, `<tk:avatar.profile>`, `<tk:badge>`, ...) are not shipped with this package.

## Installation

You can install the package via composer:

```bash
composer require datalogix/laravel-datatable
```

Optionally publish the config file:

```bash
php artisan vendor:publish --tag=datatable-config
```

## Usage

Add `InteractsWithDataTable` to a Livewire component and expose a method that builds and returns a `DataTableBuilder`. The method's name becomes the table's key, which the Blade views use to call back into the component (search, sort, pagination, actions, ...), so keep it defined as a regular named method rather than a closure:

```php
use App\Models\Post;
use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Actions\BulkAction;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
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
            ->action(Action::delete()->call('deletePost')->confirm('Are you sure?')->visible(fn (Post $post) => auth()->user()->can('delete', $post)))
            ->bulkAction(BulkAction::delete()->call('deleteSelectedPosts'));
    }

    public function deletePost(Post $post): void
    {
        $this->authorize('delete', $post);

        $post->delete();
    }

    public function render()
    {
        return view('livewire.posts-table');
    }
}
```

Render it in the component's view with the `<x-datatable>` component:

```blade
<x-datatable :builder="$this->table()" />
```

> `Action::visible()`/`->hidden()` only control whether an action is rendered — always re-check authorization inside the handler (`call()`/`handleUsing()`) itself, since `runAction()` also verifies `isVisible()` server-side but any custom Gate/Policy logic is still the developer's responsibility.

### Columns

Built-in column types: `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`. Every column supports:

```php
TextColumn::make('name', label: 'Full name')
    ->sortable()                 // or ->sortable('other_column')
    ->searchable()                // or ->searchable(mode: LikeMode::Start)
    ->filterable()                 // adds a matching filter input
    ->formatUsing(fn ($value, $row) => strtoupper($value))
    ->hide();
```

### Filters

Filters can be attached directly to a column via `->filterable()`, or added independently with `InputFilter`/`SelectFilter`:

```php
use Datalogix\DataTable\Filters\SelectFilter;

$builder->filter(
    SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published'])
);
```

For fully custom filtering logic, use `->query()`:

```php
use Datalogix\DataTable\Filters\InputFilter;

$builder->filter(
    InputFilter::make('min_price')->query(fn ($query, $value) => $query->where('price', '>=', $value))
);
```

### Search

By default, search runs over every column marked `->searchable()`. Override it explicitly, or delegate to [Laravel Scout](https://laravel.com/docs/scout):

```php
$builder->searchUsing(['title', 'body']);

// or

$builder->searchUsingScout(fn ($scoutBuilder) => $scoutBuilder->where('published', true));
```

### Row expansion

```php
$builder->expandable(fn (Post $post) => view('posts.expanded-row', ['post' => $post]));
```

### Multiple / named tables

Pass a name to `make()` to render more than one independent table in the same Livewire component — each keeps its own search/sort/filter/pagination state:

```php
public function postsTable(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'posts')->for(Post::class)->column(TextColumn::make('title'));
}

public function commentsTable(): DataTableBuilder
{
    return DataTableBuilder::make(name: 'comments')->for(Comment::class)->column(TextColumn::make('body'));
}
```

### whereLike macro

Text search/filters use a `like`-based match by default. Install [`datalogix/laravel-builder-macros`](https://github.com/datalogix/laravel-builder-macros) to get the `whereLike` query builder macro (accent/case-insensitive matching where supported); without it, the package falls back to a plain `LIKE` query.
