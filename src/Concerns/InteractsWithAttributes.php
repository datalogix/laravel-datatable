<?php

namespace Datalogix\DataTable\Concerns;

use BadMethodCallException;
use Illuminate\Support\Str;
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

    /**
     * Sets one HTML attribute, whatever its name: ->withAttribute('aria-label', 'Total'), ->withAttribute('data-id', 1).
     */
    public function withAttribute(string $name, mixed $value = true): static
    {
        $this->attributes[$name] = $value;

        return $this;
    }

    public function attributesBag(): ComponentAttributeBag
    {
        return new ComponentAttributeBag($this->attributes());
    }

    /**
     * Any other call sets an HTML attribute: ->variant('danger'), ->class('w-10'), ->disabled() (true, like
     * withAttribute()), ->disabled(null) to drop it. HTML attribute names are
     * lowercase, so a camelCase name is a misspelt method (->perPageOption(...)), refused instead of turning
     * into an attribute nobody reads.
     */
    public function __call(string $method, array $parameters): static
    {
        if (strtolower($method) !== $method) {
            throw new BadMethodCallException(sprintf('Call to undefined method %s::%s(). An HTML attribute name is lowercase: set one like that through ->withAttribute(\'%s\', ...).', static::class, $method, Str::kebab($method)));
        }

        $this->attributes[$method] = array_key_exists(0, $parameters) ? $parameters[0] : true;

        return $this;
    }
}
