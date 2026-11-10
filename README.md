# Laravel Datatable

[![Latest Stable Version](https://poser.pugx.org/datalogix/laravel-datatable/version)](https://packagist.org/packages/datalogix/laravel-datatable)
[![Total Downloads](https://poser.pugx.org/datalogix/laravel-datatable/downloads)](https://packagist.org/packages/datalogix/laravel-datatable)
[![tests](https://github.com/datalogix/laravel-datatable/actions/workflows/tests.yml/badge.svg)](https://github.com/datalogix/laravel-datatable/actions/workflows/tests.yml)
[![codecov](https://codecov.io/gh/datalogix/laravel-datatable/branch/main/graph/badge.svg)](https://codecov.io/gh/datalogix/laravel-datatable)
[![License](https://poser.pugx.org/datalogix/laravel-datatable/license)](https://packagist.org/packages/datalogix/laravel-datatable)

> Laravel Datatable is a package to build dynamic tables with search, filters, sorting, pagination, and row actions in a simple interface.

## Requirements

- PHP ^8.2
- Laravel 12 or 13
- [Livewire](https://livewire.laravel.com/) ^4.4.8
- [Tallkit](https://github.com/datalogix/tallkit) ^0.2, which provides the `tk:` Blade components the bundled views are built with (`<tk:table.*>`, `<tk:input>`, `<tk:select>`, `<tk:button>`, `<tk:avatar.profile>`, `<tk:badge>`, ...). It is installed together with this package; the column drag and resize handles need the `handle` slot of `<tk:table.column>` that it added in 0.2.

## Installation

You can install the package via composer:

```bash
composer require datalogix/laravel-datatable
```

The tables are built from tallkit's components, so include tallkit's assets in your app as its README describes. Your Tailwind build must also see the classes this package's views and columns use (tallkit's stylesheet only scans tallkit's own views), so add its paths to your CSS entry, next to tallkit's:

```css
@source '../../vendor/datalogix/laravel-datatable/resources/views';
@source '../../vendor/datalogix/laravel-datatable/src';
```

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

Add `InteractsWithDataTable` to a Livewire component and expose a method that builds and returns a `DataTableBuilder`. The method's name becomes the table's key, which the Blade views use to call back into the component (search, sort, pagination, actions, ...), so keep it defined as a regular named, public method rather than a closure, and declare its `DataTableBuilder` return type: the key arrives from the browser, so only a method declaring that type is ever called through it:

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
            ->action(Action::delete()->call('deletePost')->confirm('Are you sure?')->authorize(fn (Post $post) => auth()->user()->can('delete', $post)))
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

Render it in the component's view with the `<x-datatable>` component:

```blade
<x-datatable :builder="$this->table()" />
```

Two optional slots add your own markup: `header` goes above the table, `actions` next to the search and the settings menu (buttons such as "New post"):

```blade
<x-datatable :builder="$this->table()">
    <x-slot:header class="mb-4"><h2>Posts</h2></x-slot:header>
    <x-slot:actions><tk:button href="/posts/create" label="New post" /></x-slot:actions>
</x-datatable>
```

The builder is built again each time it's needed: once to run an action (sort, page, a row action...) and once more to render. If building it does real work, like a query for a filter's options, make the method a `#[Computed]` property and read it as `$this->table`: it's built once per request, and the table reads it the same way.

```php
use Livewire\Attributes\Computed;

#[Computed]
public function table(): DataTableBuilder { /* ... */ }
```

```blade
<x-datatable :builder="$this->table" />
```

Action closures (`visible()`, `authorize()`, `route()`, `confirm()`) run once per row on every render, so keep them cheap: a policy that queries the database runs that query for every row. Load what they need with the rows (`modifyQueryUsing(fn ($query) => $query->with(...))`) instead.

> `Action::visible()`/`->hidden()` control whether an action is rendered (`runAction()` also checks it server-side). For permissions, use `->authorize()`: it gets the row (`Action`) or the selected records (`BulkAction`), hides a row action it denies, and makes `runAction()`/`runBulkAction()` answer 403. The method `call()` names is public, though, so the browser can call it directly too (`$wire.deletePost(42)`), skipping `authorize()`, `visible()`, `confirm()` and the table's query: check the permission and the record's scope inside it as well, or use `handleUsing()`, which the browser can't reach:
>
> ```php
> Action::delete()->call('deletePost')->authorize(fn (Post $post) => auth()->user()->can('delete', $post));
> BulkAction::delete()->call('deleteSelectedPosts')->authorize(fn ($posts) => $posts->every(fn ($post) => auth()->user()->can('delete', $post)));
> ```
>
> A bulk action or a selected-rows export takes at most 1000 records at once (`'max_selection'` in the config, or `->maxSelection(...)` per table, `null` for no limit); a bigger selection is refused with a 422, never trimmed.
>
> Once every row of the page is selected and more rows match, the bulk bar offers to select all of them: the bulk action then gets every record the table lists with its current search and filters, across all pages — as long as they're within that limit. On an exportable table the bar also has an "Export selected" button: it opens the export modal (format, columns and separator as usual) for the selected rows, or with "select all" everything the table lists.

#### Properties and methods added to your component

`InteractsWithDataTable` adds these **public properties** to the component, so don't declare your own with the same names: `$dataTableStates`, `$sort`, `$page`, `$perPage`, `$search`, `$filters` (the last five are bound to the query string), `$dataTableExpandedRows`, `$dataTableBulkRecordKeys`, `$dataTableBulkAllMatching`, `$dataTableFilterDefaults`, `$dataTableExportJobs`, `$dataTableExportColumns`, `$dataTableExportColumnOrder`, `$dataTableExportFormat`, `$dataTableExportRecordKeys`, `$dataTableExportDelimiter`, `$dataTableImportJobs`, `$dataTableImportFile`, `$dataTableImportUploadTable`, `$dataTableImportHeader`, `$dataTableImportFields`, `$dataTableImportMapping` and `$dataTableImportTable`.

It also adds these **public methods**: `runAction`, `runBulkAction`, `getBulkActionConfirmMessage`, `sortNamedDataTableBy`, `pageNamedDataTableBy`, `resetNamedDataTableFilters`, `toggleDataTableRow`, `isDataTableRowExpanded`, `resolveDataTableState`, `resolveDataTableRows`, `dataTableModalName`, `dataTableStorageKey`, `exportDataTable`, and every other method with `DataTable` in its name, in either case (`runDataTableExport`, `openDataTableImport`, `dataTableImportStatus`...). Its protected helpers are named the same way (`resolveDataTableBuilder`...), except for `syncSearchFromState`-like ones for each URL-bound property, `parseSortQuery`, `parseSearchQuery`, `parseFiltersQuery`, `parsePageQuery`, `parsePerPageQuery`, `normalizeSorts`, `requireExportConfiguration`, `requireImportConfiguration` and `resolveBulkActionRecords`: keep `DataTable` and these names out of your own methods. It defines the `updatedSort()`, `updatedSearch()`, `updatedFilters()`, `updatedPage()`, `updatedPerPage()`, `updatedDataTableStates()` and `updatedDataTableImportMapping()` hooks (the URL-bound ones follow the browser's Back/Forward), so don't declare those either. It also uses Livewire's `WithFileUploads` and `WithoutUrlPagination` traits.

A table's name can't be one of the keys of its own state: `sorts`, `sort`, `page`, `perPage`, `search` or `filters`.

### Columns

Built-in column types: `TextColumn`, `NumberColumn`, `DateColumn`, `BooleanColumn`, `BadgeColumn`, `ImageColumn`, `UserColumn`, `LinkColumn`, `IconColumn`, `ColorColumn`, `FileColumn`, `ProgressColumn`, `RatingColumn`, `RelationColumn`. Every column supports:

```php
use Datalogix\DataTable\Filters\LikeMode;

TextColumn::make('name', label: 'Full name')
    ->sortable()                 // or ->sortable('other_column')
    ->searchable()                // or ->searchable(mode: LikeMode::StartsWith)
    ->filterable()                 // adds a filter fit for the column (see "Filters")
    ->formatUsing(fn ($value, $row) => strtoupper($value))
    ->copyable()                   // adds a copy-to-clipboard button next to the value
    ->exportUsing(fn ($value, $row) => $value->format('Y'))   // what goes into an exported file and the clipboard
    ->description('Shown as a tooltip on the header')
    ->truncate(40)                 // cuts long text (clips the markup of a view-based column), the whole of it in a tooltip
    ->nowrap()                     // or ->wrap(): keep the text on one line, or let it break
    ->summarize('sum', 'avg')      // aggregates under the column (see "Summaries")
    ->label('Another label')
    ->hide();                      // or ->show(), ->hidden()/->visible() (a bool or a closure getting the column)
```

A misspelt camelCase method on a column, filter, action or the builder throws (`->sortAble()` is still `sortable()`, PHP method names ignore case; `->perPageOption()` throws). A lowercase name you call sets an HTML attribute of its own — so a lowercase typo (`->sortabel()`) becomes an attribute nobody reads — like `->class('w-10')` or `->variant('danger')`. Set any other attribute with `->withAttribute('aria-label', 'Total')`.

#### Summaries

`->summarize()` shows aggregates under a column — `sum`, `avg`, `min`, `max`, `count` — over every row the table lists with its search and filters, not only the page on screen, all in one query (over the table's own query, so its `select`, `groupBy` or `withCount()` stay as they are). `count` counts the rows that have a value in the column. They're formatted like the column's values (a `NumberColumn`'s locale, decimals and currency, a `DateColumn`'s date format and cast), a count as a plain number; a `DateColumn` only takes `min`, `max` and `count`. The column has to be one of the table's own, not one read through a relation:

```php
NumberColumn::make('total')->currency('BRL')->summarize('sum', 'avg'),
TextColumn::make('id')->summarize('count'),
```

Clicking a sortable header sorts by that column alone: ascending, then descending, then back to the table's default (`->sort('created_at', 'desc')` on the builder). Shift-click adds the column to the sorts already there instead, and each sorted header then shows its place among them.

`->copyable()` copies the column's plain export value (the same value `->exportUsing()` would transform, and what ends up in an exported file), not whatever markup the column renders — so it works the same way on a `BadgeColumn` or an `ImageColumn` as it does on plain text.

A few of the built-in types take their own options:

```php
use Datalogix\DataTable\Columns\ColorColumn;
use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Columns\IconColumn;
use Datalogix\DataTable\Columns\LinkColumn;
use Datalogix\DataTable\Columns\ProgressColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\RelationColumn;

LinkColumn::make('website');                                    // links the value to itself
LinkColumn::make('name')->url(fn ($value, $row) => route('users.show', $row))->target(); // ->target(null) removes it again

IconColumn::make('status')
    ->icons(['open' => 'lock-open', 'closed' => 'lock'])         // or a closure: fn ($value, $row)
    ->colors(['open' => 'text-green-500', 'closed' => 'text-red-500']); // literal CSS classes, unlike BadgeColumn::colors()

ColorColumn::make('color')->withText();                          // shows the raw value next to the swatch (drawn only for a plain color: hex, name, rgb()/hsl()/...)

FileColumn::make('attachment')->disk('s3')->showSize();          // filename and an icon by extension; showSize() adds the size (a disk request per row)

ProgressColumn::make('completion')->max(200)->variant('accent'); // max defaults to 100

RatingColumn::make('score')->max(10);                             // max defaults to 5 stars

RelationColumn::make('tags')->attribute('name')->max(3);        // one badge per tag's name; collapses the rest into "+N"

ImageColumn::make('photo')->disk('s3')->size('h-10 w-10');      // the image's size, as CSS classes (h-16 w-16 by default); a list of paths shows each one
```

`FileColumn` and `ImageColumn` read from the `public` disk unless `->disk()` says otherwise (exports and imports use `local`); a subclass can build the link from the row by overriding `resolveUrl($value, $row)`. `RelationColumn::max()` shows at least one record. Sums and averages of a column that isn't a `NumberColumn` (a rating, a boolean) are shown as a localized number with up to 2 decimals.

Like `BadgeColumn::colors()`, `IconColumn`'s `icons()`/`colors()` also fall back to a backed enum's own `icon()`/`color()` method when the value is one and no map matches it.

`DateColumn` shows dates in the app locale's short format (`02/01/2026` in pt_BR, `01/02/2026` in en), with the time when it is a date-time; `->format('d M Y')` picks one for the column (month and day names in the app's locale), and `date.format`/`date.datetime_format` in the config for every one. `->timezone('America/Sao_Paulo')` (or `date.timezone`) shows date-times in that timezone — a date is never shifted, so it can't land on another day. Whether a value is a date or a date-time comes from the model's cast (`date` or `datetime`), or from the value itself (`2026-01-01` is a date); `->date()`/`->dateTime()` say it outright. A date-time at midnight is still a date-time; MySQL's zero date shows empty, and a Unix timestamp (a number, or a string of digits) is read as a date-time. Exports use the same date and timezone, as `Y-m-d`/`Y-m-d H:i:s`; booleans export as `1`/`0`.

`NumberColumn` shows text it is given as it is (`->formatUsing(fn ($value) => 'R$ '.$value)`, or a value like `N/A`), and exports numbers as numbers, a `DECIMAL` too, unless a float would round it: then the exact text goes into the file.

`NumberColumn` formats for the app's locale through PHP's `intl` extension (`->decimals(2)`, `->currency('BRL')`, `->prefix()`/`->suffix()`): `1.234,5` in `pt_BR`, `1,234.5` in `en`. Set `number.decimal_separator`/`number.thousands_separator` in the config to use other separators whatever the locale. Without `intl` it still works, with plain `number_format()` (`.` and `,` unless the config says otherwise), and a currency shows as its code (`BRL 1,234.50`). A number longer than a float holds (an 18-digit id) shows every digit, and a value that rounds to zero never shows as `-0`.

A column can read through relations with a dotted name — `TextColumn::make('author.name')`, `'author.company.name'`, or `'tags.*.name'` for every tag. The relations are eager loaded with the rows (no query per row), `->searchable()` and `->filterable()` match through them (`whereHas`), and `->sortable()` orders by a subquery on the related value — as long as every relation on the way holds a single record (`belongsTo`, `hasOne`...); a `sortable()` or `summarize()` column through a to-many relation throws when the table is built. A `RelationColumn` shows each related record's `->attribute()`.

A subclass of a built-in column or filter (`class StatusColumn extends BadgeColumn`) keeps rendering with its parent's view; call `->view('your.view')` in its `configure()` to give it one of its own. Any column can also render a view of yours for its cells: `->view('posts.status-cell', fn ($value, $row) => [...])`, the data as an array or a closure. Override its `defaultFilter(string $name): ?Filter` to choose the filter `filterable()` gives it.

A "Columns" submenu in the settings (cog) menu — alongside Import and Export — lets users show/hide columns (their choice is remembered in the browser; `->hide()` sets a column's initial state). Each column header also gets its own hide button, next to the pin/drag/resize controls, so a column can be hidden right from the table without opening the menu. Hiding a column also hides its filter (and clears it, so a filter can't keep narrowing the table without being visible); once no filter is left on screen, the filter row disappears too. It's off by default — turn it on globally with `'column_toggle' => true` in `config/datatable.php`, or per table:

```php
$builder->columnToggle();   // ->columnToggle(false) disables it again
```

Showing, hiding, reordering, resizing and pinning columns are done by the table of tallkit (`<tk:table>`); the data table decides which of them are on, what each column can do, and hands that to the table (see "Table columns" in the tallkit README for the props and the events).

Columns can also be reordered by dragging: each column header gets a grip handle on its right, and only the handle starts a drag (clicking the title still sorts). While you drag, the cells of every row move along with the header and the whole column is highlighted (the slide is skipped for users who prefer reduced motion). The order is remembered in the browser (`localStorage`, one entry per table) and restored on the next visit. It's off by default — turn it on globally with `'column_draggable' => true` in `config/datatable.php`, or per table:

```php
$builder->columnDraggable();   // ->columnDraggable(false) disables it again
```

A column hidden through the "Columns" menu doesn't take part in the reordering: it keeps its slot, and when it is shown again it reappears where it was. The expand, select-all and actions columns always stay in place. Reordering relies on Livewire 4's bundled `x-sort` plugin.

Columns can be resized too: drag the right edge of a column header to change its width, or double-click that edge to fit the column to its content. A column can't be made narrower than its widest content (the header and the rows on screen, never under 80px), so nothing gets cut off — except for long text: that minimum stops at 400px, so a column of long descriptions can still be narrowed (its text is cut off), while a double click still fits it to the whole text. The widths are remembered in the browser (`localStorage`, one entry per table) and restored on the next visit. It's off by default — turn it on globally with `'column_resizable' => true` in `config/datatable.php`, or per table:

```php
$builder->columnResizable();                      // ->columnResizable(false) disables it again
$builder->columnResizable(maxMinWidth: 300);      // a different ceiling for the minimum; 0 removes it
```

The ceiling for the minimum (400px) is also set globally with `'column_max_min_width'` in `config/datatable.php` (`null` removes it).

The table keeps filling its container: the last visible column takes whatever room the others leave, so widening a column takes room from that one first, and once it is down to its own minimum (or when you widen the last column itself) the table scrolls horizontally. Making the last column narrower has no visible effect while there is room left to fill. The minimum follows the rows on screen (it is measured again after every update): a column is never shown narrower than its content needs, and goes back to the width you gave it on rows that need less, so the saved width is never rewritten by what happens to be on the page. It works together with reordering and hiding: each width stays with its column.

With column show/hide, reordering, resizing or pinning on, a "Reset columns" item in the settings menu puts the shown/hidden columns, the order, the widths and the pins back to what the code declares.

The table's `columnDraggable()` and `columnResizable()` (and their config values) are only the default: each column can decide for itself, and its own setting wins whichever way the table is set.

```php
TextColumn::make('id')->draggable(false);      // no grip: it can't be dragged, and stays in its slot
TextColumn::make('email')->resizable(false);   // no resize handle: it is as wide as its content
TextColumn::make('name')->resizable();         // resizable even where the table isn't (->draggable() works the same way)
```

A column that can't be dragged is anchored to the slot it was declared in: it has no grip and it never moves. The other columns can't be dropped onto it, but they can be dragged past it: with `A`, a locked `B` and `C`, dragging `A` over `C` swaps them (`C`, `B`, `A`) and `B` stays where it is (an order saved in the browser before the column was locked can't move it either). Dragging needs at least two columns that can be dragged. A column that can't be resized has no handle and always takes the width of its content, whatever is done to the other columns.

Any column can also be pinned, the way the actions column is: it stays in view, at the left edge, while the table scrolls horizontally. Mark a column as sticky to start it pinned, and let the user pin and unpin columns with a pin button on each header (it's off by default, like resizing):

```php
TextColumn::make('id')->sticky();               // starts pinned
$builder->columnPinnable();                     // a pin button on every header; ->columnPinnable(false) removes it
TextColumn::make('email')->pinnable(false);     // ...except this one (->pinnable() turns it on for a single column)
```

```php
// config/datatable.php
'column_pinnable' => true,
```

With several pinned columns, each one stops right after the pinned columns before it. A pinned column keeps the slot it has: the other columns can be dragged past it, and it can't be dragged itself until it is unpinned (a sticky column can be dragged as soon as the user can unpin it). The pins are remembered in the browser with the order and the widths, and "Reset columns" puts them back to the columns marked sticky.

The actions column, when a table has one, stays pinned to the right edge while the table scrolls horizontally. It is not a data column: it takes no part in reordering, resizing or the show/hide menu.

### Filters

Filters can be attached directly to a column via `->filterable()`, or added independently:

```php
use Datalogix\DataTable\Filters\BooleanFilter;
use Datalogix\DataTable\Filters\DateRangeFilter;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Filters\LikeMode;
use Datalogix\DataTable\Filters\NumberRangeFilter;
use Datalogix\DataTable\Filters\SelectFilter;

$builder
    ->filter(InputFilter::make('title', placeholder: 'Title...'))                       // contains what was typed
    ->filter(SelectFilter::make('status')->options(['draft' => 'Draft', 'published' => 'Published']))
    ->filter(SelectFilter::make('tag')->options(Tag::pluck('name', 'id'))->multiple())  // any of the picked options
    ->filter(SelectFilter::make('state')->options(State::class))                        // an enum's cases (label() when it has one); records ([['id' => 1, 'name' => 'A']]), a model class or a query work too
    ->filter(BooleanFilter::make('is_active')->labels('Active', 'Inactive'))            // yes, no, or either
    ->filter(DateRangeFilter::make('created_at', label: 'Created'))                     // from one day to another, both included, in date.timezone (->timezone(), ->dateOnly() for a DATE column without a `date` cast)
    ->filter(NumberRangeFilter::make('price')->defaultValue(['from' => 10]));           // a minimum and/or a maximum
```

`filterable()` gives a `BooleanColumn` a `BooleanFilter`, a `DateColumn` a `DateRangeFilter`, a `NumberColumn` a `NumberRangeFilter`, and any other column an `InputFilter`; with options (`filterable(['a' => 'A'])`, or an enum class: `filterable(Status::class)`) it is a `SelectFilter`, with a mode (`filterable(mode: 'startsWith')`) an `InputFilter`. A filter named differently from the database column it matches says which one with `->column('posts.status')` (the name still keys its value in the URL). A plain list of options (`['draft', 'published']`) sends its keys (`0`, `1`): give the values as keys (`['draft' => 'Draft']`) when the column holds the text.

An `InputFilter` matches values that contain what was typed; `->like(LikeMode::StartsWith)` changes how, `->like(null)` makes it an exact match and `->fullText()` a full text one. A `SelectFilter` only ever applies the values among its options, and only one of them unless it is `multiple()`: anything else the browser sends is dropped, and so is a date or number range bound that isn't one.

When the search, a filter, a sort, the page or the page size differs from the table's defaults, a "Clear filters" button appears next to the settings menu: it puts the sorts, page, page size, search and filters back to what the code declares. An `InputFilter` ignores an array value, unless it has its own `->query()`, which receives the value as it came.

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
use Datalogix\DataTable\Filters\LikeMode;

$builder->searchUsing(['title', 'body']);                          // "contains", like ->searchable()
$builder->searchUsing(['title' => LikeMode::StartsWith, 'code' => false]); // a mode, or false/null for an exact match

// or

$builder->searchUsingScout(fn ($scoutBuilder) => $scoutBuilder->where('published', true));
```

With Scout and no sort to follow (the user's or the table's default), the hits are listed in the order the engine ranked them, best match first; `->searchUsingScout(orderByRelevance: false)` lists them by primary key instead.

Matching ignores case on every database: without the whereLike macro (see below), it goes through Laravel's own `whereLike()`, which Postgres runs as `ILIKE` — a plain `LIKE` there would tell "Ada" from "ada". An exact match (a `SelectFilter`, a `false` mode) compares by the column's type on every database, and still uses its index: `10` finds `10.00`, `1` finds `true`, a uuid matches whatever its case, and a value the column can't hold (`abc` against a number, an invalid date) finds nothing — instead of MySQL reading it as `0`, or an error on Postgres or SQL Server. The search term is cut to 255 characters (`'max_search_length'`, `null` for no limit). Scout search asks the engine for up to 1000 hits (`'scout_limit'`), since engines otherwise return a single page of 20; call `->take()` in the callback to choose your own.

Rows are always ordered by the primary key last, after any sort, so rows that tie on the sorted column keep a stable order between pages (grouped, distinct and union queries are left alone). Turn it off with `->stableSort(false)`.

### Pagination, actions and appearance

```php
$builder
    ->perPage(25)                                 // the default page size (config: per_page)
    ->perPageOptions([10, 25, 50, 100])           // what the footer's select offers (config: per_page_options); each once, sorted, the default among them; [] hides it
    ->withoutPagination()                         // every row on one page (->withPagination() turns it back on)
    ->emptyMessage('No posts yet.')               // config: empty_message
    ->loading('spinner')                          // the loading overlay's variant, false for none (config: loading)
    ->actionsAsDropdown()                         // row actions in a menu once a row has 3 or more (->actionsAsDropdown(threshold: 1) always; ->actionsInline())
    ->recordKeyName('uuid')                       // the attribute that identifies a row, the primary key by default
    ->columnMaxMinWidth(300);                     // the most a resizable column's minimum width can be (config: column_max_min_width)
```

The `<table>` itself gets the attributes of `table` in the config (`hover`, `border`, `verticalLines`, `horizontalLines`, as tallkit's `<tk:table>` names them), or of `->setAttributes([...])` on the builder, which replaces them all (add or change one with `->withAttribute('verticalLines', false)`; a camelCase name can't be set through a magic method like `->hover()`).

Row actions link to a named route (the row is its parameter unless told otherwise), any URL, or call a component method. `Action::show()`, `Action::edit()` and `Action::delete()` come with their name, icon and color; `BulkAction::delete()` too:

```php
Action::make('show', icon: 'eye')->route('teams.posts.show', ['team' => 'team_id', 'post' => 'id']); // parameters read from the row
Action::make('preview')->route('posts.preview', fn (Post $post) => ['post' => $post->slug]);
Action::make('docs')->url('https://example.com/docs');           // or ->url(fn (Post $post) => ...)
Action::make('archive')->handleUsing(fn (Post $post) => $post->archive());
```

Action closures get the row first (`fn (Post $post, Action $action)`); column closures (`formatUsing()`, `LinkColumn::url()`...) get the value first (`fn ($value, $row)`). A `visible()`/`hidden()` closure gets `($row, $action)` on a row action, `($action)` on a bulk action and `($column)` on a column. A route parameter read through a relation (`['user' => 'author.id']`) loads it when the rows didn't: eager load it to avoid a query per row. A route that doesn't exist throws while `app.debug` is on, and hides the action otherwise. A link action with `confirm()` opens, once confirmed, where the link would: in a new tab for `target('_blank')`, with a full page load for another site or a file. Like a column, an action subclass can set itself up in `configure()`.

A bulk action can be hidden like a row action (`->visible()`/`->hidden()`, a closure gets the action); with none of them visible, the table shows no checkboxes. By default a bulk action clears the selection once it ran: `->keepSelection()` leaves the rows selected for another action. When more rows match than the selection limit allows, the bulk bar says so instead of offering to select them all.

### State (URL & session)

Sorts, page, per-page, search and filters are kept in the URL query string (bookmarkable, shareable, back/forward works). They're also kept in the session, so a fresh visit with no query string of its own — the user left the table, came back later, or opened the page from a plain link — picks up right where they left it instead of resetting. A URL that carries any of a table's state (a shared link, a bookmark) shows exactly that, without the session filling in the rest; the session only applies to a visit with nothing of that table in the URL. Cleared filters leave the URL, except a filter with a default the user emptied, which stays as an empty value so a reload keeps it empty. The session entry is per Livewire component, so two pages that each declare a `posts()` table don't restore each other's state. It's on by default — turn it off globally with `'persist_state' => false` in `config/datatable.php`, or per table:

```php
$builder->persistState(false);   // ->persistState() enables it again
```

Two instances of one component on a page (`<livewire:posts :category="1" />` and `:category="2"`) would share what they remember — the session state and the column layout. Give each one a key of its own:

```php
$builder->persistKey("category-{$this->category}");
```

A sort the table can't do (a column that is no longer sortable, or any name typed into the URL) is dropped, and the table sorts by its default. `->sort('created_at', 'desc')` takes `asc` or `desc` in any case; anything else throws.

### Row expansion

```php
$builder->expandable(fn (Post $post) => view('posts.expanded-row', ['post' => $post]));
```

The expansion is only built for rows the user opened (so a heavy one doesn't slow down every page), and an open row stays open across searches, sorting and paging.

### Export / Import

Requires [`league/csv`](https://github.com/thephpleague/csv) 9.27+ and/or [`openspout/openspout`](https://github.com/openspout/openspout) 4.x (install at least one; XLSX import also needs `league/csv` for its error report).

```php
use Illuminate\Support\Carbon;

$builder
    ->exportable(fn ($config) => $config->except(['secret_column']))   // all columns exportable by default
    ->importable(fn ($config) => $config
        ->field('title', fn ($field) => $field->required())      // customize a column-derived field
        ->field('published_at', fn ($field) => $field->castUsing(fn ($value) => Carbon::parse($value)))
        ->except(['secret_column'])                               // or ->only([...]) to restrict
        ->upsert(uniqueBy: ['slug'])
        ->fillUsing(fn (array $row) => [...$row, 'team_id' => auth()->user()->team_id]));
```

Instead of a closure, `exportable()` and `importable()` take a class of its own — handy once the setup grows, or to share it between tables. Give its name (it's made through the container, so the constructor can ask for dependencies) or an instance:

```php
use Datalogix\DataTable\Export\ExportConfiguration;
use Datalogix\DataTable\Export\ExportDefinition;

class PostsExport implements ExportDefinition
{
    public function __construct(protected Repository $config) {} // Illuminate\Contracts\Config\Repository, or any other dependency

    public function configure(ExportConfiguration $config): void
    {
        $config->except(['secret_column'])->async(5000);
    }
}
```

```php
use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\ImportDefinition;

class PostsImport implements ImportDefinition
{
    public function configure(ImportConfiguration $config): void
    {
        $config->field('title', fn ($field) => $field->required())->upsert(uniqueBy: ['slug']);
    }
}
```

```php
$builder->exportable(PostsExport::class)->importable(PostsImport::class);
```

Every column declared with `->column()` becomes a mappable import field by default (same label, optional) — except the model's primary key, which is never offered — so users can match uploaded file columns against them without any extra setup. `->upsert(uniqueBy: ['slug'], updateColumns: ['title'])` updates only those columns of an existing record (all of the row's by default). Use `->field()` to mark a field required, add validation `->rules()`, or cast the raw value; use `->only()`/`->except()` to restrict which columns are offered, or `->field()` to register a field that has no matching column at all. When mapping columns, the UI pre-fills each file header against a field with a matching name or label (case/spacing-insensitive), so the user usually only has to fix mismatches instead of mapping everything by hand.

A column read through a relation (`author.name`, a `RelationColumn`), or with any other dotted name (a JSON `meta.color`, a joined `users.email`), is not offered on its own: saving a row only writes the model's own attributes by their plain name, so its value would be dropped or fail the save. To import one, declare it with `->field()` and turn it into attributes in `->fillUsing()`:

```php
use App\Models\Author;
use Illuminate\Support\Arr;

->importable(fn ($config) => $config
    ->field('author.name')
    ->fillUsing(fn (array $row) => [
        ...Arr::except($row, 'author.name'),
        'author_id' => Author::firstOrCreate(['name' => $row['author.name']])->id,
    ]))
```

Upserting by the primary key — `->upsert(uniqueBy: ['id'])` — makes the round trip work: export the table, edit the file in a spreadsheet, import it back, and each row updates the record it came from. The `id` column is then offered for mapping; a row with an empty `id` is a new record, and an `id` the table doesn't list is a row error, never a record created with that key. With `fast: true`, each chunk is written in a single `upsert` statement (falling back to one row at a time when the database refuses the batch, so a bad row still only fails itself). It writes what the model would — `$fillable`/`$guarded`, casts and mutators apply, and what `fillUsing()` adds is kept — but fires no model events. Upsert keys are looked up and written as the model stores them (a lowercasing mutator on `email` included), on both paths. An expression index (`lower(email)`) can't back the keys; on MySQL, a table with one makes a fast upsert go one row at a time. A row with a blank key is always a new record. A row that shares the value of another unique index with a record of another key goes through one at a time, so it can't update that record; a partial unique index (Postgres, SQLite) can't back a fast upsert.

An upsert only ever updates records the table itself lists: matches are looked up through the builder's query (`for()`/`modifyQueryUsing()` included), and a row whose key matches a record outside of it is reported as a row error instead of overwriting it. New records are written through the model, though, so the table's query constraints don't carry over to them: use `->fillUsing()` to add scope attributes such as `team_id` to every row. Attributes it adds are set even when they aren't in the model's `$fillable`, since they come from your code, not from the uploaded file. A value it changes in a field of the file is filled like the file's own (a `trim()` doesn't open a guarded column): to force a column the file could also bring, leave it out of the fields (`->except(['team_id'])`) and add it in `fillUsing()`.

CSV files are written the way Excel expects them: with a UTF-8 BOM (so accents show right) and separated by `;` where the app's locale uses a decimal comma, like `pt_BR` (`,` otherwise). Set `export.csv.delimiter`/`export.csv.bom` in the config to choose. The export modal also lets the user pick the separator for their own Excel (`,` or `;`), starting at that default: Excel follows the language of the user's system, which the app's locale may not match. Imported CSV files may use `,`, `;`, tab or `|` (detected from the header line, the first one that isn't blank), in UTF-8 or Windows-1252 — the "CSV" an older Excel saves. Date and time cells of an XLSX file come in as `Y-m-d`/`Y-m-d H:i:s` strings, the same as a CSV has (the file doesn't say whether a cell is a date or a date-time, so a date-time at exactly midnight comes in as `Y-m-d`; a `date` rule or cast takes both); an XLSX file is read sheet after sheet as long as each one starts with the same header (as a big export writes it). Numbers export as numbers, except a code with a leading zero (`007`, a zip code) or a number longer than the 15 digits a spreadsheet holds (an 18-digit id), which stay text; a CSV separated by `;` writes them with a decimal comma, as the Excel that expects `;` reads them, and a number column of an import takes a decimal comma back (`1,500` is read as 1.5 only where the locale uses a decimal comma). Every cell of an XLSX import comes in as text, like a CSV's, so a rule like `string` or `digits` sees the same value from both. A date-time exported in `date.timezone` (or the column's `->timezone()`) is read back in it on import, so a round trip never shifts it; a `castUsing()` on the field replaces that.

Export and import files may live on any disk (`'disk'` under `export`/`import` in the config), a remote one like S3 included. Every export — in the request or in the background, "Export selected" included — is written to that disk, and the browser then goes to a short-lived signed URL (`download.ttl`, 300 seconds) that streams it and deletes it once sent; an error report too. A download that fails on the way can be tried again (one the client drops is only noticed where the server doesn't buffer the response). The URL is relative (so a scheme forced for generated URLs behind a proxy doesn't break its signature), keeps the app's subdirectory when it is served from one, and only works for whoever started the job: the same user, or the same session for a guest. The route is named `datatable.download` (`DataTableDownloadController::url($type, $id)` signs one), with the prefix and middleware under `download` in the config; it is registered with the app's routes, so `php artisan route:cache` keeps it with the config it was cached with. The queued jobs run on the connection, queue and timeout set under `export.queue`/`import.queue`. An import commits one chunk at a time (`chunk_size`, 200 rows by default), with every row in a savepoint of its own: a row that fails is reported and undone alone, the rest of its chunk still goes in. For all or nothing instead, make it atomic — if any row fails, nothing is imported, and the error report still lists every failing row. An atomic import runs in a single transaction, so it shows no progress until it is done (a status written from inside it would stay uncommitted in a cache kept in the database), and only sees a cancel the database lets it read:

```php
->importable(fn ($config) => $config->atomic())
```

Since rows are written inside a transaction, anything a model observer or event sends out (a job, a mail...) should wait for the commit — `ShouldQueueAfterCommit`, `afterCommit()` — or it may go out for a row that is then rolled back.

What runs in the background needs what the page and the queue worker can both reach:

- **A shared cache** for the job status (`export.job_status.cache_store`/`import.job_status.cache_store`, the app's default cache otherwise). With the `array` driver the worker writes the status into its own memory and the page waits forever; a warning is logged when that setup is seen.
- **A shared disk** (`export.disk`/`import.disk`) when the app runs on more than one server: on the `local` disk, an export file stays on the server whose worker made it, and an uploaded import file on the one that received it.

- **A `retry_after` longer than the job's timeout** on the queue connection (`export.queue.timeout` is 600 seconds, `import.queue.timeout` 900). Laravel's default `retry_after` is 90: a longer job is then handed to a second worker while the first still runs. A warning is logged when a queued job sees that setup. The second delivery leaves the first run's status and files alone while that run still reports progress; once it hasn't for longer than `retry_after` (its worker was killed, ran out of memory...), the job is marked as failed. With the recommended setup (a `retry_after` longer than the timeout) and the `pcntl` extension that enforces the timeout, a job whose worker died is marked as failed when it is delivered again; a failed job stays failed even if its first run goes on. A job that runs out of its own timeout fails like any other, and its files are removed. A job whose status already expired writes a new one when it goes on.

Files nobody downloaded are deleted by `php artisan datatable:prune-files`, once they're older than the `job_status.ttl` of their export/import — except a file whose job still has a status (being written, waiting in the queue, or still offered for download). A queued job's status, and a cancel of it, lives for `job_status.queued_ttl` (a day) until the job starts, so an upload waiting in a busy queue is kept that long, and a job cancelled meanwhile still stops. It runs hourly through the app's scheduler on its own; set `prune_files.schedule` to `false` in the config to schedule it yourself.

While a background export or import runs, its modal shows how many rows it has done and has two buttons, both closing the modal: **Cancel** stops the job at its next chunk, or as it finishes (an export leaves no file; an import keeps the rows it already saved, unless it is `atomic()`), and **Close** only stops waiting for it. Each table has its own background export and import, so starting one in a second table doesn't lose the first. Reopened later, the modal shows the job as it is then: a file that expired or was pruned meanwhile is said so, instead of a download that fails.

The error report of an import says which rows failed and why. A row the database refused says only that (the database's own message, with its SQL and other rows' values, goes to the log, once per import). An empty CSV header cell at the end of the line (`name;email;;`, as Excel saves it) is ignored, blank lines are skipped (the report still names each row by its row in the file — a quoted value spanning several lines is one row — or `Sheet2!5` on a following sheet of an XLSX file), and the apostrophe an export put in front of a formula-like value (`'=SUM(A1)`) is taken off again when the file is imported back — only that one: `'-5` stays as it is. A value that already started with that apostrophe (`'=x` typed into a cell) can't be told apart, and comes back without it. An uploaded file of the wrong type or bigger than `import.max_file_size` (in kilobytes, 10240 by default) is refused under the file field, and a file is imported only after it was prepared (its header read) for that table. An XLSX export writes every text as text, so a value like `=HYPERLINK(...)` never runs as a formula, cuts a cell longer than Excel holds (32,767 characters) instead of failing, and goes on in a new sheet, header included, past Excel's 1,048,576 rows.

Export and import are offered only to the users their `->authorize(fn (DataTableBuilder $builder) => ...)` lets through (`$builder->canExport()`/`canImport()`). On the export or import configuration (the `$config` of `exportable()`/`importable()`), `->chunkSize(500)` sets how many rows are read or written at a time, and `->withMountState(['team'])` the public component properties a queued job gets back before it builds the table (none by default: a table whose query depends on one, like `$this->team`, needs it listed).

When a job is done, a `DataTableExportFinished` (`exportId`, `dataTableKey`, `disk`, `path`) or `DataTableImportFinished` (`importId`, `dataTableKey`, `result` — an `ImportResult` with `processed`, `created`, `updated`, `errorCount`, `rolledBack` — and `errorReportPath`/`errorReportDisk`, where the error report was written) event is dispatched.

Exported rows come out in the order the table shows them, its current sort included, the selected rows of "Export selected" too. The export modal starts with the columns the user sees ticked, in the order they dragged them to; columns they hid are listed unticked, after those.

Exports and imports run right away, in the request, unless `$config->async($thresholdRows)` says otherwise: then an export of that many rows or more, or an import of a file that big, goes to the queue, and a smaller one still runs at once. Without `async()` nothing needs a queue worker. "Export selected" always runs in the request: a selection is at most `max_selection` rows.

Async exports (`$config->async($thresholdRows)`) and imports run in a queued job as the user who started them, so `->authorize()` and a query scoped to `auth()->user()` behave the same in the worker as in the request. When one fails because the file can't be read or the user lost the permission, the modal says so; any other failure shows a generic message (the exception goes to the log).

Before an import is queued, the column mapping is checked: at least one file column has to be matched, and no field to two of them — the error shows under the select.

### Multiple / named tables

Each table method of a component is its own table — its own search/sort/filter/pagination state, kept under its name, which defaults to the method's name. The table is found again by that method's name (its key), so the method must be public and declare the `DataTableBuilder` return type; a builder made in a helper (`$this->makeTable()`) or a closure needs `make(key: 'postsTable')` naming the public method that returns it. Pass a name to `make()` to choose another one (it shows in the URL: `?search[posts]=...`); it can't contain a dot:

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

Text search/filters use a `like`-based match by default. Install [`datalogix/laravel-builder-macros`](https://github.com/datalogix/laravel-builder-macros) to get the `whereLike` query builder macro (accent-insensitive matching too, where supported); without it, the package uses Laravel's own `whereLike()`, which ignores case on every database (`ILIKE` on Postgres).
