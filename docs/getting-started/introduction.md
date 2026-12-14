# Introduction

Server-driven data tables for Laravel and Livewire: columns, search, filters, sorting, pagination, row and bulk actions, row expansion, summaries, and CSV/XLSX export and import.

You describe the table in PHP, as a method of a Livewire component, and render it with one Blade tag. Querying, state and permissions stay on the server; the views are built from [tallkit](https://github.com/datalogix/tallkit)'s components.

## Example

A table of posts: search, sort by a header, filter by status, the total of views and pages of five. It is a method of a Livewire component ([A first table](first-table.md) shows the whole component).

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->sortable()->searchable(),
            BadgeColumn::make('status')->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber'])->filterable(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
            NumberColumn::make('views')->sortable()->summarize('sum'),
            DateColumn::make('published_at', label: 'Published')->sortable(),
        )
        ->sort('published_at', 'desc')
        ->perPage(5);
}
```

## How it works

A table is three pieces:

- **A builder.** A public method of your Livewire component returns a `DataTableBuilder`: the model or query the rows come from, the columns, filters and actions. It is plain configuration, made again on each request.
- **A trait.** `InteractsWithDataTable` on the component keeps each table's state (sorts, page, search, filters) and answers what the browser asks: sort by this column, go to that page, run this action.
- **A tag.** `<x-datatable :builder="$this->table()" />` in the component's view renders the table, with the rows of the current page.

Every search, sort or click is a Livewire request: the server runs the query again and sends back the new rows. Nothing about the data or the permissions lives in the browser, so an action or an editable cell is checked on the server each time it runs.

## Features

- **Columns**: text, number, date, boolean, badge, image, user, link, icon, color, file, progress, rating, flag, relation, JSON, code and key columns, and editable toggle, checkbox, select, text/number and rating columns; dotted names read through relations (`author.name`); summaries (sum, avg, min, max, count). Users can show, hide, reorder, resize and pin columns. See [Columns](../columns/columns.md), [Column types](../columns/column-types.md) and [Arranging columns](../columns/arranging-columns.md).
- **Search and filters**: global search (`like`, exact or Laravel Scout), select (with a searchable combobox for long lists), boolean, input, date range (on a calendar with presets), number range and deleted-rows filters, next to the search or in a panel. See [Filters](../filters-and-search/filters.md) and [Search](../filters-and-search/search.md).
- **Editable cells**: switches, checkboxes, selects, text and number fields and stars (and a searchable combobox) that save the row from the table, validated and authorized on the server; a refused change shows why in the cell and goes back, a saved one dispatches `DataTableCellUpdated`. See [Editable cells](../columns/editable-cells.md).
- **Actions**: row and bulk actions with confirmations and per-row permissions. See [Row actions](../actions/actions.md) and [Bulk actions](../actions/bulk-actions.md).
- **State**: sorts, page, search and filters kept in the URL and, by default, the session. See [State](../tables/state.md).
- **Tables**: pagination, row expansion, several tables per component, dense, striped and sticky-header looks, slots and HTML attributes. See [Tables](../tables/tables.md) and [Rows and expansion](../tables/rows.md).
- **Export and import**: CSV and XLSX, import fields with validation and upserts, an error report, signed downloads, run inline or on a queue. See [Export](../export-and-import/export.md), [Import](../export-and-import/import.md) and [Queues](../export-and-import/queues.md).

Apps using [Laravel Boost](https://github.com/laravel/boost) get this package's guidelines automatically.

## Requirements

- PHP ^8.2
- Laravel 12.14+ or 13
- [Livewire](https://livewire.laravel.com/) ^4.4.8
- [tallkit](https://github.com/datalogix/tallkit) 1.x, installed with this package. It provides the `tk:` Blade components the views are built with (`<tk:table.*>`, `<tk:input>`, `<tk:button>`, ...) and the browser side of column drag, resize, pin and visibility.
- Tailwind CSS 4, which tallkit is styled with

Optional, only for the features that use them:

| Package                                                                       | Needed for                                                           |
| ----------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| [`league/csv`](https://github.com/thephpleague/csv) ^9.29.1                   | CSV export and import, and the import error report (XLSX included)   |
| [`openspout/openspout`](https://github.com/openspout/openspout) ^4.19 or ^5.0 | XLSX export and import                                               |
| [`laravel/scout`](https://laravel.com/docs/scout)                             | Search through `searchUsingScout()`                                  |
| `ext-intl`                                                                    | Numbers formatted for the app's locale, decimal commas on CSV import |

Without `league/csv` or `openspout/openspout`, an export or import fails with a message naming the package to install, and a Scout search fails on a model without Scout's `Searchable` trait. Without `ext-intl`, numbers are formatted with PHP's `number_format()` and a flag column shows the country code instead of its name.

Next: [Installation](installation.md), then [A first table](first-table.md).
