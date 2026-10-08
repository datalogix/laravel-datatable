<?php

namespace Datalogix\DataTable\Import;

use Illuminate\Support\Facades\Validator;

class RowValidator
{
    public function validate(ImportConfiguration $config, array $row): array
    {
        $rules = [];

        foreach ($config->fields() as $field) {
            // The row is flat: a field named "meta.color" is one key, not "color" inside "meta", which is how
            // the validator would read it unescaped.
            $rules[str_replace('.', '\.', $field->name())] = $field->validationRules();
        }

        if ($rules === []) {
            return [];
        }

        $validator = Validator::make($row, $rules);

        return $validator->fails() ? $validator->errors()->all() : [];
    }
}
