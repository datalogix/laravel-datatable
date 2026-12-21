# Editable cells

Editable columns let the user change a row right in the table, and save the change at once: no form, no save button.

## Example

Every cell saves the post as soon as it changes: the title (required, up to 120 characters), the status, the stars and the featured switch.

```php live
use App\Models\Post;
use Datalogix\DataTable\Columns\InputColumn;
use Datalogix\DataTable\Columns\RatingColumn;
use Datalogix\DataTable\Columns\SelectColumn;
use Datalogix\DataTable\Columns\ToggleColumn;
use Datalogix\DataTable\DataTableBuilder;

public function table(): DataTableBuilder
{
    return DataTableBuilder::make()
        ->for(Post::class)
        ->column(
            InputColumn::make('title')->rules(['required', 'max:120']),
            SelectColumn::make('status')->options(['draft' => 'Draft', 'published' => 'Published', 'archived' => 'Archived']),
            RatingColumn::make('rating')->editable(),
            ToggleColumn::make('featured'),
        )
        ->perPage(5);
}
```

## Editable columns

| Type | Shows | Saves |
| --- | --- | --- |
| [`ToggleColumn`](#togglecolumn-and-checkboxcolumn) | A switch | `true` or `false` |
| [`CheckboxColumn`](#togglecolumn-and-checkboxcolumn) | A checkbox | `true` or `false` |
| [`SelectColumn`](#selectcolumn) | A select, or a combobox with a search box | One of its options |
| [`InputColumn`](#inputcolumn) | A text or number field | The text, or the number |
| [`RatingColumn` with `editable()`](#ratingcolumn-with-editable) | Stars to click | A whole number of stars |

They take every [option of a column](columns.md#options-of-every-column), and these, shared by all of them:

| Method | What it does | Default |
| --- | --- | --- |
| `editable(...)` | `false`, or a closure getting the row, shows the value without letting it be changed (a disabled control). | Editable (a `RatingColumn`: read-only) |
| `authorize(fn ($record, $value) => ...)` | Who may make the change: a closure getting the record and the new value (a Gate check, a policy...). | Anyone who sees the row |
| `rules(...)` | Laravel validation rules the new value must pass: `'max:120'`, `['required', 'email']`. | None |
| `updateUsing(fn ($record, $value, $column) => ...)` | Saves the value your way. | Sets the attribute and saves the model |

```php
use Datalogix\DataTable\Columns\ToggleColumn;

ToggleColumn::make('featured')
    ->authorize(fn (Post $post, bool $value) => auth()->user()->can('update', $post))
    ->editable(fn (Post $post) => ! $post->is_locked);          // a disabled switch where it returns false
```

## ToggleColumn and CheckboxColumn

A switch (`ToggleColumn`) or a checkbox (`CheckboxColumn`) that turns a boolean attribute on and off. They work the same way: pick the control that fits the table.

```php
ToggleColumn::make('featured');
CheckboxColumn::make('approved');
```

They accept only `true` or `false`. Their `filterable()` is a `BooleanFilter`.

## SelectColumn

A select that changes an attribute to one of its options: a status, a category, an assignee.

```php
use Datalogix\DataTable\Columns\SelectColumn;

SelectColumn::make('status')
    ->options(Status::class)
    ->updateUsing(fn (Post $post, string $value) => $post->transitionTo($value));

SelectColumn::make('city_id')->options(City::class)->searchableOptions(); // a combobox with a search box, for long lists
```

| Method | What it does | Default |
| --- | --- | --- |
| `options(...)` | The options, as a `SelectFilter`'s `options()` takes them: `value => label` pairs (grouped ones too), an enum class (its `label()` when it has one), a model class or a query (its records), or records (each one's `id` or `value`, and its `name`, `label`, `title` or `text`). | None |
| `searchableOptions()` | A combobox with a search box (tallkit's `tk:combobox`) instead of a plain select. | Off |

Only a value among the options is saved. A model class or a query runs once per table build, the first time the options are needed. A plain list (`['draft', 'published']`) sends its keys (`0`, `1`): give the values as keys (`['draft' => 'Draft']`) when the column holds the text. `searchableOptions()` is not the column's `searchable()`, which puts it in the table's search. Its `filterable()` is a `SelectFilter` with the same options.

## InputColumn

A text field, or a number field with `numeric()`, saved when the user leaves it or presses Enter. Esc puts the saved value back.

```php
use Datalogix\DataTable\Columns\InputColumn;

InputColumn::make('title')->rules(['required', 'max:120'])->placeholder('Untitled');
InputColumn::make('stock')->numeric()->rules('max:1000');   // the number, up to a thousand
```

| Method | What it does | Default |
| --- | --- | --- |
| `numeric()` | A number field: it saves only a number, is right-aligned, and its `filterable()` is a `NumberRangeFilter`. | Text |
| `placeholder('Untitled')` | The text shown in an empty field, even a read-only one (a closure gets the value and the row). | None |

A text field saves its text trimmed; an emptied one saves `""`, so add `required` to its `rules()` to refuse it. An emptied number field is always refused, as it isn't a number.

## RatingColumn with editable()

A [`RatingColumn`](column-types.md#ratingcolumn) is read-only until `editable()`: the user then rates the row by clicking a star.

```php
RatingColumn::make('rating')->editable();
RatingColumn::make('rating')->editable(fn (Post $post) => $post->author_id === auth()->id());
```

It accepts a whole number of stars, from 1 to `max()`.

## How a change is saved

A change goes to the component's `updateDataTableCell()`, which:

1. finds the row in the table's own query (a row out of the table's scope is a 404);
2. checks that `editable()` lets it be changed (a 403: the cell was disabled);
3. takes only a value the column accepts (a bool, one of the select's options, text or with `numeric()` a number, a whole number of stars up to `max()`);
4. checks it against the column's `rules()`, then asks `authorize()`;
5. saves it, through `updateUsing()` or onto the model;
6. dispatches a `Datalogix\DataTable\Events\DataTableCellUpdated` event.

While a change saves, its cell takes no other click and pulses.

By default the column's attribute is set and the model saved (`setAttribute()` and `save()`), so mass assignment doesn't apply: the column is the allowlist. A column on a relation (`author.active`), or a save of your own, needs `updateUsing()`; without it, such a column throws.

The `DataTableCellUpdated` event carries `dataTableKey`, `column`, `record`, `value`, `previousValue` and `componentName`: listen to it for an audit trail or a notification. A listener that throws is reported, and the value stays saved.

## Validation and authorization

A refused change is put back on screen, with its reason under the cell:

- a value the column doesn't accept: "This value is not accepted.";
- a value that fails `rules()`: the rule's message, under the column's label;
- a change `authorize()` doesn't allow: "You may not make this change.".

The rules of a numeric field or a rating compare the number (`max:10` is ten), not its length.

Without `authorize()`, whoever sees the row can change it: give one whenever not every user of the table may.

The field is described by the message (`aria-describedby`), so a screen reader reads the reason with it. A `->view()` of yours for an editable column gets the message's id as `$describedBy` (null without one) to do the same.
