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

            foreach ($config->fields() as $field) {
                // The row is flat: a field named "meta.color" is one key, not "color" inside "meta", which is how
                // the validator would read it unescaped.
                $key = str_replace('.', '\.', $field->name());

                $this->rules[$key] = $field->validationRules();
                $this->attributes[$key] = __($field->getLabel());
            }
        }

        if ($this->rules === []) {
            return [];
        }

        $validator = Validator::make($row, $this->rules, [], $this->attributes);

        return $validator->fails() ? $validator->errors()->all() : [];
    }
}
