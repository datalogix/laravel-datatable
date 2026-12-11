# Your own columns

There are three ways to change how a column looks, from the lightest to the most complete.

## A view for one column

Any column can render a view of yours for its cells. The view gets `$value` (after `formatUsing()`), `$row`, `$column` and `$original` (the row's value before `formatUsing()`, what a map keyed by value should read), plus the data you pass, as an array or a closure:

```php
TextColumn::make('status')->view('posts.status-cell', fn ($value, $row) => [
    'isLate' => $row->due_at?->isPast(),
]);
```

A closure's parameters are matched by name (`$value`, `$row`, `$column`), or else by position in that order.

## A subclass

A subclass of a built-in column (`class StatusColumn extends BadgeColumn`) keeps rendering with its parent's view. Override `configure()` to give it settings of its own, `defaultView()` to give it a view of its own, and `defaultFilter(string $name): ?Filter` to choose the filter `filterable()` gives it:

```php
use Datalogix\DataTable\Columns\BadgeColumn;

class StatusColumn extends BadgeColumn
{
    protected function configure(): static
    {
        return $this->colors(['draft' => 'zinc', 'published' => 'green'])->sortable();
    }

    protected function defaultView(): ?string
    {
        return 'columns.status';
    }
}
```

The same goes for filters. A class that extends `Column` directly renders its value as escaped text unless it names a view.

## Defaults for every column of a class

`configureUsing()`, in a service provider, sets what every column of a class gets when it is made: see [Defaults for every column](columns.md#defaults-for-every-column).
