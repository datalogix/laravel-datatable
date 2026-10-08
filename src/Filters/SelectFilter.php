<?php

namespace Datalogix\DataTable\Filters;

class SelectFilter extends Filter
{
    protected array $options = [];

    public function options(array $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Only the declared options (their keys, grouped options included) get through, one or several:
     * a value the select never offered is dropped instead of reaching the query.
     */
    protected function acceptedValue(mixed $value): mixed
    {
        $allowed = $this->optionKeys($this->options);

        if (is_array($value)) {
            return array_values(array_filter(
                $value,
                static fn (mixed $item): bool => is_scalar($item) && in_array((string) $item, $allowed, true),
            ));
        }

        return is_scalar($value) && in_array((string) $value, $allowed, true) ? $value : null;
    }

    /**
     * @return array<int, string>
     */
    protected function optionKeys(array $options): array
    {
        $keys = [];

        foreach ($options as $key => $label) {
            array_push($keys, ...(is_array($label) ? $this->optionKeys($label) : [(string) $key]));
        }

        return $keys;
    }
}
