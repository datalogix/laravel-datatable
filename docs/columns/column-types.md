# Column types

Every column type the package ships, what it shows and the options of its own.

## Example

Four types side by side: the title as text, the rating as stars, the views as a number in the app's locale and the publication as a relative date.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->truncate(30),
            RatingColumn::make('rating'),
            NumberColumn::make('views'),
            DateColumn::make('published_at', label: 'Published')->since(),
        )
        ->perPage(5);
}
```

## Overview

Each type is a class in `Datalogix\DataTable\Columns`. Most render through a tallkit component; `TextColumn`, `NumberColumn` and `DateColumn` render escaped text.

| Group | Types |
| --- | --- |
| Text, numbers and dates | [`TextColumn`](#textcolumn), [`NumberColumn`](#numbercolumn), [`DateColumn`](#datecolumn) |
| Status and labels | [`BooleanColumn`](#booleancolumn), [`BadgeColumn`](#badgecolumn), [`IconColumn`](#iconcolumn), [`ColorColumn`](#colorcolumn), [`FlagColumn`](#flagcolumn), [`ProgressColumn`](#progresscolumn), [`RatingColumn`](#ratingcolumn) |
| Links, media and files | [`LinkColumn`](#linkcolumn), [`ImageColumn`](#imagecolumn), [`FileColumn`](#filecolumn) |
| People and relations | [`UserColumn`](#usercolumn), [`RelationColumn`](#relationcolumn) |
| Code and data | [`CodeColumn`](#codecolumn), [`JsonColumn`](#jsoncolumn), [`KbdColumn`](#kbdcolumn) |
| Editable | [`ToggleColumn`, `CheckboxColumn`, `SelectColumn`, `InputColumn`](editable-cells.md), and `RatingColumn` with `editable()` |

Classes given to a column as CSS (`IconColumn::classes()`, `BooleanColumn::classes()`, `ImageColumn::classes()`) must be written out in full in a file your Tailwind build scans: a class name put together in code isn't found.

## TextColumn

The value as escaped text: a title, a name, an email, a code. It has no options of its own; the [options of every column](columns.md#options-of-every-column) shape it (`truncate()`, `formatUsing()`, `copyable()`...).

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->sortable()->searchable()->truncate(40),
            TextColumn::make('author.name', label: 'Author')->copyable(),
        )
        ->perPage(5);
}
```

```php
TextColumn::make('title')->sortable()->searchable()->truncate(50);
```

A backed enum shows as its value, a list as its items joined by commas. Its `filterable()` is a text filter that matches values containing what was typed.

## NumberColumn

A number formatted for the app's locale: `1.234,5` in `pt_BR`, `1,234.5` in `en`. Use it for amounts, quantities and prices: it is right-aligned, and its `filterable()` is a `NumberRangeFilter` (a minimum and/or a maximum).

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\NumberColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            NumberColumn::make('views')->sortable(),
            NumberColumn::make('rating')->decimals(1)->suffix(' / 5'),
        )
        ->perPage(5);
}
```

```php
NumberColumn::make('views');                                  // 1,234
NumberColumn::make('price')->currency('BRL');                 // R$ 1.234,50 in pt_BR
NumberColumn::make('weight')->decimals(2)->suffix(' kg');     // 12.50 kg
NumberColumn::make('amount_cents')->currency('BRL')->cents(); // R$ 10,50 for a stored 1050, in pt_BR
```

| Method | What it does | Default |
| --- | --- | --- |
| `decimals(2)` | Always shows this many decimals (rounded). | Up to 3, without trailing zeros; a currency's own (2 for most) |
| `currency('BRL')` | Formats as an amount of that currency, its symbol where the locale puts it. | None; `currency()` alone is `USD` |
| `prefix('~ ')` / `suffix(' kg')` | Text before or after the number. | None |
| `cents()` | For an amount stored as an integer in the currency's minor unit (`1050` for `10.50`): divides it by 100 wherever the column shows or takes it. `cents(1000)` for a currency with 3 decimals (BHD); `cents(false)` turns it off. | Off: the stored value as it is |

How it formats:

- It uses PHP's `intl` extension. Without `intl` it still works, with plain `number_format()` (`.` and `,` unless the config says otherwise), and a currency shows as its code (`BRL 1,234.50`).
- Set `number.decimal_separator`/`number.thousands_separator` in tallkit's config (`config/tallkit.php`) to use other separators whatever the locale. They apply to the summaries, counts and the pagination too.
- Numbers round half up (`2.5` is `3`), with `intl` or without it.
- A number longer than a float holds (an 18-digit id) shows every digit.
- A value that rounds to zero never shows as `-0`.
- Text it is given is shown as it is: what `formatUsing()` returns (`->formatUsing(fn ($value) => 'R$ '.$value)`), or a value that isn't a number (`N/A`).

With `cents()`, the cells, the summaries (sum, average, min, max) and the export (`10.5` in an XLSX) show the amount, an import reads `10.5` back as `1050`, and the column's range filter takes amounts (`10.50`) and filters by the stored value (`1050`). The queries and sorting still run on the stored column, and `formatUsing()` and `exportUsing()` receive the amount. Use it instead of dividing in `formatUsing()`, which leaves the summaries, export and filter in cents.

It exports numbers as numbers, so a spreadsheet can add them up, a `DECIMAL` too, unless a float would round it (more than 15 digits): then the exact text goes into the file. A code with a leading zero (`007`) stays text.

## DateColumn

A date or a date-time, in the app locale's short format (`02/01/2026` in pt_BR, `01/02/2026` in en), with the time when it is a date-time. Its `filterable()` is a `DateRangeFilter`, which follows the column's `date()`/`dateTime()` and timezone.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\DateColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            DateColumn::make('published_at', label: 'Published')->format('d M Y')->sortable(),
        )
        ->perPage(5);
}
```

```php
DateColumn::make('published_at');                                    // 02/01/2026 14:30:00 in pt_BR
DateColumn::make('published_at')->format('d M Y');                  // 02 Jan 2026 in en
DateColumn::make('published_at')->timezone('America/Sao_Paulo');
DateColumn::make('updated_at')->since();                             // 5 minutes ago
```

| Method | What it does | Default |
| --- | --- | --- |
| `format('d M Y')` | A PHP date format for the column; month and day names come out in the app's language. | `date.format`/`date.datetime_format` in `config/datatable.php`, else the locale's short format |
| `timezone('America/Sao_Paulo')` | Shows date-times in that timezone (the user's own, say) instead of the one they are stored in. | `date.timezone` in the config, else none |
| `since()` | Relative time ("5 minutes ago", "in 2 days", through tallkit's `tk:time`), the exact date in a tooltip. | Off |
| `date()` / `dateTime()` | Says outright whether the values are dates or date-times. | Worked out per row (below) |

Dates and date-times:

- Whether a value is a date or a date-time comes from the model's cast (`date` or `datetime`, a relation's own model for `author.born_on`), or else from the value itself (`2026-01-01` is a date); `->date()`/`->dateTime()` say it outright.
- A date is never moved to another timezone, so it can't land on another day. A date-time at midnight is still a date-time.
- MySQL's zero date (`0000-00-00`) shows empty.
- A Unix timestamp (a number, or a string of digits) is read as a date-time.
- Text from `formatUsing()` is shown as it is; a value that can't be read as a date too.

Exports use the same date and timezone, as `Y-m-d`/`Y-m-d H:i:s` (and `since()` doesn't change that). An import reads a date-time of that format back from the display timezone into the app's, so a file exported and imported again doesn't move it. As a summary, a `DateColumn` takes only `min`, `max` and `count`.

## BooleanColumn

An icon for a yes/no value: a green check for true, a red cross for false, a gray dash for no value (`null`). Screen readers hear "Yes" or "No". Its `filterable()` is a `BooleanFilter`.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\BooleanColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            BooleanColumn::make('featured'),
        )
        ->perPage(5);
}
```

```php
BooleanColumn::make('featured');
BooleanColumn::make('featured')
    ->icons(true: 'thumb-up', false: 'thumb-down', null: null)   // null: nothing for no value
    ->classes(false: 'text-amber-500');
```

| Method | What it does | Default |
| --- | --- | --- |
| `icons(true:, false:, null:)` | The icon of each state; `null: null` shows nothing for no value. | `check`, `close`, `minus` |
| `classes(true:, false:, null:)` | The icon's CSS classes for each state, its color above all. | `text-green-500`, `text-red-500`, `text-zinc-400` |

Both take named arguments: the states you leave out go back to their default. It exports as `1`/`0`. To let the user change the value from the table, use a [`ToggleColumn` or a `CheckboxColumn`](editable-cells.md#togglecolumn-and-checkboxcolumn).

## BadgeColumn

The value in a colored badge: a status, a category, a plan. Use it when each value has a color (and optionally an icon) of its own.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\BadgeColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            BadgeColumn::make('status')
                ->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber'])
                ->icons(['draft' => 'pencil', 'published' => 'check', 'archived' => 'archive']),
        )
        ->perPage(5);
}
```

```php
BadgeColumn::make('status')
    ->colors(['draft' => 'zinc', 'published' => 'green', 'archived' => 'amber'])
    ->icons(['published' => 'check']);

BadgeColumn::make('status')->dot(pulse: true);    // only a colored dot, the text as its tooltip
```

| Method | What it does | Default |
| --- | --- | --- |
| `colors([...])` | The badge's color for each value, a tallkit color name (`green`, `red`...): an array keyed by value, or a closure getting the value and the row. | Neutral |
| `icons([...])` | An icon before the text, for each value, read like `colors()`. | None |
| `size('sm')` | `xs`, `sm`, `md`, `lg`, `xl`, `2xl` or `3xl`. | `md` |
| `solid()` | The full color with light text, instead of the soft background. | Off |
| `rounded()` | Fully rounded corners. | Off |
| `dot(pulse: false)` | Shows only a dot in the value's color, its text as the tooltip and accessible name; `pulse: true` adds a ring around it. | Off |

With an enum cast, `colors()` and `icons()` can be left out: an enum with a `color()` method gives the badge's color, and one with `icon()` its icon. A map is read first, matching the enum's value; the enum's method is used when no key matches. A closure's answer is always used, even `null`.

```php
enum Status: string
{
    case Draft = 'draft';
    case Published = 'published';

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'zinc',
            self::Published => 'green',
        };
    }
}

BadgeColumn::make('status');   // colored by Status::color()
```

The badge shows the value's text (an enum's value), untranslated: use `formatUsing()` to show a label instead. `colors()` and `icons()` still read the row's own value, so `->formatUsing(fn ($status) => ucfirst($status))` keeps `'published' => 'green'`.

## IconColumn

Only an icon, picked by the value: a state that reads best as a symbol (a lock, a cloud, a warning). The value's text is the icon's accessible name; a value with no icon shows nothing.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\IconColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            IconColumn::make('status')
                ->icons(['draft' => 'pencil', 'published' => 'check', 'archived' => 'archive'])
                ->classes(['draft' => 'text-zinc-400', 'published' => 'text-green-500', 'archived' => 'text-amber-500']),
        )
        ->perPage(5);
}
```

```php
IconColumn::make('visibility')
    ->icons(['public' => 'globe', 'private' => 'lock'])
    ->classes(['public' => 'text-green-500', 'private' => 'text-zinc-400']);
```

| Method | What it does | Default |
| --- | --- | --- |
| `icons([...])` | The icon for each value: an array keyed by value, or a closure getting the value and the row. | None |
| `classes([...])` | The icon's CSS classes for each value, read the same way. | None |

`classes()` takes literal CSS classes (`text-green-500`), unlike `BadgeColumn::colors()`, which takes a color name: an icon has no color of its own. Like `BadgeColumn`, it falls back to an enum's own methods when the value is one and no map matches it: `icon()` for the icon and `iconClass()` for the classes (not `color()`, which stays the badge's color name).

## ColorColumn

A round swatch of the color the value holds: a label's color, a theme color.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\ColorColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            ColorColumn::make('color')->withText(),
        )
        ->perPage(5);
}
```

```php
ColorColumn::make('color');              // the swatch alone, the color as its accessible name
ColorColumn::make('color')->withText();  // the swatch and the value next to it
```

| Method | What it does | Default |
| --- | --- | --- |
| `withText()` | Shows the value next to the swatch. | Off |

The swatch is drawn only for a plain color: a hex code (`#3b82f6`), a color name (`red`), or a color function with only numbers, units and separators inside (`rgb()`, `hsl()`, `oklch()`...). Any other value is shown as text, without a swatch, so the value can't add CSS of its own to the page.

## FlagColumn

A country's flag (tallkit's `tk:flag`), from its two-letter ISO 3166-1 code (`br`, `US`). The country's name, in the app's language, is the flag's tooltip and alternative text.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\FlagColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            FlagColumn::make('country')->withText(),
        )
        ->perPage(5);
}
```

```php
FlagColumn::make('country');
FlagColumn::make('country')->circle()->size('sm')->withText();   // a round flag and "Brazil" next to it
```

| Method | What it does | Default |
| --- | --- | --- |
| `circle()` | A round flag. | Off |
| `size('sm')` | `xs`, `sm`, `md`, `lg`, `xl`, `2xl` or `3xl`. | `md` |
| `withText()` | Shows the country's name next to the flag. | Off |

The name comes from PHP's `intl` extension; without it, the code itself is shown (`BR`). A value that isn't a two-letter code shows nothing.

## ProgressColumn

A progress bar filled by the value: a completion, a quota used, a stock level.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\ProgressColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            ProgressColumn::make('views')
                ->max(9000)
                ->color('blue')
                ->thresholds([50 => 'green']),
        )
        ->perPage(5);
}
```

```php
ProgressColumn::make('completion');                         // 0 to 100
ProgressColumn::make('storage_used')
    ->max(5000)
    ->color('blue')
    ->thresholds([80 => 'amber', 100 => 'red']);            // amber from 80%, red when full
```

| Method | What it does | Default |
| --- | --- | --- |
| `max(200)` | The value that fills the bar (above zero). | `100` |
| `color('blue')` | The bar's color, a tallkit color name, or `accent` for the accent color. | Neutral |
| `thresholds([80 => 'amber'])` | The color the bar takes from a percentage on; below the first one it keeps `color()`. | None |

The bar stays between empty and full whatever the value. No value shows nothing; `0` shows an empty bar. The column's label is the bar's accessible name.

## RatingColumn

Stars (tallkit's `tk:rating`), with half stars: `4.5` is four and a half. Use it for scores and reviews.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            RatingColumn::make('rating')->color('amber')->size('md')->sortable(),
        )
        ->perPage(5);
}
```

```php
RatingColumn::make('rating');                                  // 5 small yellow stars
RatingColumn::make('score')->max(10)->color('red')->size('md');
```

| Method | What it does | Default |
| --- | --- | --- |
| `max(10)` | The number of stars (at least 1). | `5` |
| `color('red')` | The filled stars' color name. | Yellow |
| `size('md')` | `xs`, `sm`, `md`, `lg`, `xl`, `2xl` or `3xl`. | `sm` |
| `editable()` | Lets the user rate the row by clicking a star: see [Editable cells](editable-cells.md#ratingcolumn-with-editable). | Read-only |

The value is rounded to the nearest half star, between 0 and `max()`. No value shows nothing; `0` shows empty stars. Screen readers hear the rating ("4.5 of 5").

## LinkColumn

The value as a link: a website, or a name that leads to the record's page.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\LinkColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            LinkColumn::make('author.email', label: 'Email')->url(fn ($email) => 'mailto:'.$email),
        )
        ->perPage(5);
}
```

```php
LinkColumn::make('website');                                                    // links the value to itself
LinkColumn::make('title')->url(fn ($value, $row) => route('posts.show', $row));
LinkColumn::make('source_url')->external();                                     // opens in a new tab
```

| Method | What it does | Default |
| --- | --- | --- |
| `url(...)` | Where the link goes: a fixed URL, or a closure getting the value and the row. | The value itself |
| `external()` | Opens the link in a new tab (with `rel="noopener noreferrer"`). | Off |

The `url()` closure gets the row's own value, not what `formatUsing()` made of it, so formatting the text never moves the link. A URL whose scheme tallkit doesn't allow (only `http`, `https`, `mailto`, `tel`, `sms` and `whatsapp` by default, `tallkit.url.allowed_schemes`; never `javascript:` or `data:`), or a cell with no text, shows the text without a link.

## ImageColumn

The image the value points to: a photo, a thumbnail, a logo. The value is a path on a storage disk or a URL; a list of them (an array cast) shows each image.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\ImageColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            ImageColumn::make('cover')->classes('h-10 w-10'),
        )
        ->perPage(5);
}
```

```php
ImageColumn::make('cover');                                    // from the public disk
ImageColumn::make('photo')->disk('s3')->classes('h-10 w-10');
```

| Method | What it does | Default |
| --- | --- | --- |
| `disk('s3')` | The storage disk the paths are on. | `public` |
| `classes('h-10 w-10')` | The image's CSS classes, its size above all. | `h-16 w-16` |

A value that already is a URL (`https://...`, `//...`, or a `data:image/` URL) is used as it is; any other path gets the disk's URL. Images load lazily, with the column's label as their alternative text. A subclass can build the URL from the row by overriding `getUrl($value, $row)`.

## FileColumn

A link to the file the value points to: the filename, with an icon by its extension, opened in a new tab. A list of paths (an array cast) shows each file.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\FileColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            FileColumn::make('attachment'),
        )
        ->perPage(5);
}
```

```php
FileColumn::make('attachment');
FileColumn::make('contract')->disk('s3')->withSize();   // "contract.pdf (2 KB)"
```

| Method | What it does | Default |
| --- | --- | --- |
| `disk('s3')` | The storage disk the paths are on. | `public` |
| `withSize()` | Shows each file's size next to its name. | Off |

`withSize()` asks the disk for the size of every file on every render: one request per file on S3. A value that already is a URL is linked as it is (its name decoded from the URL); a `data:` URL is never linked. A subclass can build the link from the row by overriding `getUrl($value, $row)`.

`FileColumn` and `ImageColumn` read from the `public` disk unless `->disk()` says otherwise; exports and imports keep their files on `local`.

## UserColumn

A user's avatar, name and, under the name, their description or email (tallkit's `tk:avatar.profile`). Name the relation that holds the user, or, on a table of users, one of the row's own attributes: the row is then the user.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            UserColumn::make('author')->size('sm'),
        )
        ->perPage(5);
}
```

```php
UserColumn::make('author');                                         // on posts: the post's author
UserColumn::make('author')->size('sm')->subtitle(fn ($user, $row) => $user->role);
UserColumn::make('name');                                           // on users: the row itself
UserColumn::make('company')->logo();                                // a logo, shown whole
```

| Method | What it does | Default |
| --- | --- | --- |
| `size('sm')` | The avatar's and the texts' size: `xs`, `sm`, `md`, `lg`, `xl`, `2xl` or `3xl`. | `md` |
| `subtitle(...)` | The text under the name: a closure getting the user and the row, or `false` for the name alone. | The user's description, else the email |
| `logo()` | Shows the image whole, on white and inset so the circle does not cut its corners (tallkit's logo mode), instead of cropping it to fill the avatar: for the logos of companies or organizations. | Cropped, for photos of people |

On a relation, `sortable()`, `searchable()` and `filterable()` go by the user's name (`author.name`), and the column exports the user's name. A row with no related user (a post without an author) shows nothing.

## RelationColumn

The related records of a to-many relation as a row of badges, or of overlapping avatars: a post's tags, a team's members.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\RelationColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            RelationColumn::make('author')->attribute('name')->color('blue'),
        )
        ->perPage(5);
}
```

```php
RelationColumn::make('tags')->attribute('name')->limit(3)->color('blue');  // "laravel" "php" "+2"
RelationColumn::make('members')->attribute('name')->avatars()->limit(5);   // initials, "+N" for the rest
```

| Method | What it does | Default |
| --- | --- | --- |
| `attribute('name')` | What to show of each related record. | None |
| `limit(3)` | How many to show before the rest collapse into a "+N" chip (at least 1). | All of them |
| `color('blue')` | The badges' color name. | Neutral gray |
| `avatars()` | Overlapping avatars with each one's initials instead of badges. | Off |

Without `attribute()`, a relation of models throws: a model has no text of its own to show. `sortable()`, `searchable()` and `filterable()` match the attribute (`tags.name`), whether they are called before or after `attribute()`; a to-many relation can't be sorted, though (see [Columns on relations](columns.md#columns-on-relations)). A record with nothing to show (a tag without a name) is left out. It exports as the list of texts, joined by commas.

## CodeColumn

A framed block of code (tallkit's `tk:code`), highlighted by Highlight.js: a query, a snippet, a log line.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\CodeColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title')->truncate(15),
            CodeColumn::make('snippet')->maxLines(1),
        )
        ->perPage(5);
}
```

```php
CodeColumn::make('query')->language('sql');
CodeColumn::make('stack_trace')->maxLines(5)->highlight(false);
```

| Method | What it does | Default |
| --- | --- | --- |
| `language('sql')` | The language to highlight (`sql`, `php`, `json`...); `null` detects it. | Detected |
| `maxLines(5)` | Cuts a longer block to this many lines, ending in "…", the whole code in the cell's tooltip; `null` shows it all. | `3` |
| `highlight(false)` | Shows plain text, without loading Highlight.js. | On |

The tooltip keeps the code's indentation. A `tooltip()` of the column's own replaces it.

## JsonColumn

An array, an object or a JSON string as formatted, colored JSON (tallkit's `tk:pretty-print-json`): a payload, a settings object. It has no options of its own.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\JsonColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            JsonColumn::make('payload'),
        )
        ->perPage(5);
}
```

```php
JsonColumn::make('payload');
```

Long JSON reads better in a [row expansion](../tables/rows.md#row-expansion) than in a cell. No value shows nothing. It exports as JSON.

## KbdColumn

The value in a keyboard key box (tallkit's `tk:kbd`): a key, a shortcut, a short code.

```php live collapsed
use App\Models\Post;
use Datalogix\DataTable\Columns\KbdColumn;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            TextColumn::make('title'),
            KbdColumn::make('shortcut')->shortcut(),
        )
        ->perPage(5);
}
```

```php
KbdColumn::make('key');                     // Enter
KbdColumn::make('shortcut')->shortcut();    // "mod.k" shows as ⌘K on a Mac, Ctrl+K elsewhere
```

| Method | What it does | Default |
| --- | --- | --- |
| `shortcut()` | Reads the value as a shortcut in Alpine's syntax (`mod.k`) and shows the keys of the user's platform. | Off |
| `size('md')` | `xs`, `sm`, `md`, `lg`, `xl`, `2xl` or `3xl`. | `sm` |
