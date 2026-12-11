# Laravel Datatable

[![Latest Stable Version](https://poser.pugx.org/datalogix/laravel-datatable/version)](https://packagist.org/packages/datalogix/laravel-datatable)
[![Total Downloads](https://poser.pugx.org/datalogix/laravel-datatable/downloads)](https://packagist.org/packages/datalogix/laravel-datatable)
[![datalogix](https://github.com/datalogix/laravel-datatable/actions/workflows/datalogix.yml/badge.svg)](https://github.com/datalogix/laravel-datatable/actions/workflows/datalogix.yml)
[![codecov](https://codecov.io/gh/datalogix/laravel-datatable/branch/main/graph/badge.svg)](https://codecov.io/gh/datalogix/laravel-datatable)
[![License](https://poser.pugx.org/datalogix/laravel-datatable/license)](https://packagist.org/packages/datalogix/laravel-datatable)

Server-driven data tables for Laravel and Livewire: columns, search, filters, sorting, pagination, row and bulk actions, editable cells, row expansion, summaries, and CSV/XLSX export and import.

```bash
composer require datalogix/laravel-datatable
```

A table is one method of your Livewire component:

```php
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;
use Datalogix\DataTable\Livewire\Concerns\InteractsWithDataTable;
use Livewire\Component;

class Posts extends Component
{
    use InteractsWithDataTable;

    public function table(): DataTableBuilder
    {
        return DataTableBuilder::make()
            ->for(Post::class)
            ->column(
                TextColumn::make('title')->searchable()->sortable(),
                BadgeColumn::make('status')->filterable(['draft' => 'Draft', 'published' => 'Published']),
                DateColumn::make('published_at', label: 'Published')->sortable(),
            );
    }

    public function render(): string
    {
        return '<div><x-datatable :builder="$this->table()" /></div>';
    }
}
```

Requires PHP 8.2+, Laravel 12.14+ or 13, Livewire 4.4.8+ and [TALLKit](https://github.com/datalogix/tallkit).

## Documentation

Installation, a first table, every column type and the guides, with live examples: **[laravel-datatable.datalogix.com.br](https://laravel-datatable.datalogix.com.br/)**

## License

The MIT License (MIT). See [LICENSE](LICENSE).
