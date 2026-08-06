<?php

namespace Datalogix\DataTable\Filters;

class SelectFilter extends Filter
{
    protected mixed $options = [];

    public function options($options): static
    {
        $this->options = $options;

        return $this;
    }

    public function getOptions(): mixed
    {
        return $this->options;
    }
}
