<?php

namespace Datalogix\DataTable\Columns;

use Closure;
use Datalogix\DataTable\DataTableBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Js;
use LogicException;

/**
 * A cell the user changes in place (ToggleColumn, SelectColumn): the change goes to the component's
 * updateDataTableCell(), which finds the row in the table's own query, checks editable() and authorize(), takes
 * only a value the column accepts, and saves it through updateUsing() or onto the model's attribute.
 */
abstract class EditableColumn extends Column
{
    protected bool|Closure $editable = true;

    protected ?Closure $authorizeUsing = null;

    protected ?Closure $updateUsing = null;

    protected array|string|null $rules = null;

    protected ?DataTableBuilder $table = null;

    /**
     * The value the browser sent, as the column saves it, or null when it is not one the column accepts.
     */
    abstract public function acceptedValue(mixed $value): mixed;

    public function usingTable(DataTableBuilder $table): static
    {
        $this->table = $table;

        return $this;
    }

    /**
     * False, or a closure getting the row, shows the value without letting it be changed.
     */
    public function editable(bool|Closure $editable = true): static
    {
        $this->editable = $editable;

        return $this;
    }

    public function isEditable(mixed $row): bool
    {
        return $this->table instanceof DataTableBuilder && (bool) ($this->editable instanceof Closure ? ($this->editable)($row) : $this->editable);
    }

    /**
     * A field to fill in shows no placeholder(): only the value of a row it can't be changed on does.
     */
    protected function showsPlaceholder(mixed $row): bool
    {
        return ! $this->isEditable($row);
    }

    /**
     * Laravel validation rules the new value must pass, on top of what the column accepts: 'max:120', ['email'].
     */
    public function rules(array|string|null $rules): static
    {
        $this->rules = $rules;

        return $this;
    }

    /**
     * The first message rules() gives for an accepted value, under the column's label; null when it passes.
     */
    public function getValidationError(mixed $value): ?string
    {
        if ($this->rules === null) {
            return null;
        }

        $rules = [...$this->baseRules(), ...(is_string($this->rules) ? explode('|', $this->rules) : $this->rules)];
        $validator = Validator::make(['value' => $value], ['value' => $rules], [], ['value' => __($this->getLabel())]);

        return $validator->fails() ? $validator->errors()->first('value') : null;
    }

    /**
     * Rules that go before rules(), so that its size rules measure the right thing ('numeric' makes max:10 a value).
     *
     * @return array<int, mixed>
     */
    protected function baseRules(): array
    {
        return [];
    }

    /**
     * Who may change the value: a closure getting the record and the new value (a Gate check, a policy...).
     * Without one, whoever sees the row can.
     */
    public function authorize(Closure $callback): static
    {
        $this->authorizeUsing = $callback;

        return $this;
    }

    public function isAuthorized(mixed $record, mixed $value): bool
    {
        return ! $this->authorizeUsing instanceof Closure || (bool) ($this->authorizeUsing)($record, $value);
    }

    /**
     * Saves the value your way: a closure getting the record, the value and the column. By default the column's
     * attribute is set and the model saved; a column on a relation ("author.active") needs this.
     */
    public function updateUsing(Closure $callback): static
    {
        $this->updateUsing = $callback;

        return $this;
    }

    public function update(mixed $record, mixed $value): void
    {
        if ($this->updateUsing instanceof Closure) {
            ($this->updateUsing)($record, $value, $this);

            return;
        }

        if (! $record instanceof Model || str_contains($this->getName(), '.')) {
            throw new LogicException("The [{$this->getName()}] column can't save to that row itself: tell it how with ->updateUsing(fn (\$record, \$value) => ...).");
        }

        $record->setAttribute($this->getName(), $value);
        $record->save();
    }

    /**
     * Names one row's cell, for its error message and the event that puts a refused change back.
     *
     * @internal Used by the package's views and updateDataTableCell().
     */
    public function getCellKey(mixed $row): ?string
    {
        return $this->table instanceof DataTableBuilder ? 'dataTableCells.'.$this->table->key.'.'.$this->getName().'.'.$this->table->recordKey($row) : null;
    }

    /**
     * The Livewire call that saves a change of this row's cell, $value being the JavaScript expression of the new value.
     *
     * @internal Used by the package's views.
     */
    public function getUpdateCall(mixed $row, string $value): ?string
    {
        if (! $this->table instanceof DataTableBuilder) {
            return null;
        }

        return 'updateDataTableCell('.implode(', ', [
            Js::from($this->table->key),
            Js::from($this->getName()),
            Js::from($this->table->recordKey($row)),
            $value,
        ]).')';
    }
}
