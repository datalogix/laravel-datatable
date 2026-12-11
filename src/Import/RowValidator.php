<?php

namespace Datalogix\DataTable\Import;

use Illuminate\Support\Facades\Validator;

class RowValidator
{
    protected ?ImportConfiguration $config = null;

    protected array $rules = [];

    protected array $attributes = [];

    public function validate(ImportConfiguration $config, array $row): array
    {
        // The fields are read once per import, not once per row.
        if ($this->config !== $config) {
            $this->config = $config;
            $this->rules = [];
            $this->attributes = [];

            foreach ($config->getFields() as $field) {
                // The row is flat: a field named "meta.color" is one key, not "color" inside "meta", which is how
                // the validator would read it unescaped.
                $key = str_replace('.', '\.', $field->getName());

                $this->rules[$key] = $field->getValidationRules();
                $this->attributes[$key] = __($field->getLabel());
            }
        }

        if ($this->rules === []) {
            return [];
        }

        // One validator per row: a validator keeps the fields an exclude_* rule left out of one row, and would skip
        // them for every row after it.
        $validator = Validator::make($row, $this->rules, [], $this->attributes);

        return $validator->fails() ? $validator->errors()->all() : [];
    }
}
