<?php

namespace Datalogix\DataTable\Columns;

use JsonSerializable;

/**
 * Formatted, colored JSON (tallkit's tk:pretty-print-json) of an array, an object or a JSON string: a payload, a
 * settings object. Long ones read better in a row expansion. Exports as JSON.
 */
class JsonColumn extends Column
{
    protected function defaultView(): ?string
    {
        return $this->resolveView();
    }

    /**
     * The value as tk:pretty-print-json takes it: the data itself, or a JSON string; null for nothing to show.
     */
    public function getData(mixed $value): mixed
    {
        return blank($value) ? null : $value;
    }

    protected function plainExportValue(mixed $value): string|int|float|bool|null
    {
        if (is_array($value) || $value instanceof JsonSerializable) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return parent::plainExportValue($value);
    }
}
