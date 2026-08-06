<?php

namespace Datalogix\DataTable\Concerns;

use Illuminate\View\ComponentAttributeBag;

trait InteractsWithAttributes
{
    protected array $attributes = [];

    public function attributes(): array
    {
        return $this->attributes;
    }

    public function setAttributes(array $attributes): static
    {
        $this->attributes = $attributes;

        return $this;
    }

    public function attributesBag(): ComponentAttributeBag
    {
        return new ComponentAttributeBag($this->attributes());
    }

    public function __call(string $method, array $parameters): static
    {
        $this->attributes[$method] = $parameters[0] ?? null;

        return $this;
    }
}
