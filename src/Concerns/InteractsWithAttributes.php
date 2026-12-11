<?php

namespace Datalogix\DataTable\Concerns;

use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Tappable;
use Illuminate\View\ComponentAttributeBag;

/**
 * HTML attributes, set through attributes() or withAttribute(), never through a method named after them: a
 * misspelt method is an error, not an attribute nobody reads. Also ->when()/->unless()/->tap(), as in the rest
 * of Laravel.
 */
trait InteractsWithAttributes
{
    use Conditionable;
    use Tappable;

    protected array $attributes = [];

    /**
     * Replaces every HTML attribute; null leaves one out of the tag.
     */
    public function attributes(array $attributes): static
    {
        $this->attributes = $attributes;

        return $this;
    }

    /**
     * Sets one HTML attribute, whatever its name: ->withAttribute('class', 'w-10'), ->withAttribute('data-id', 1).
     */
    public function withAttribute(string $name, mixed $value = true): static
    {
        $this->attributes[$name] = $value;

        return $this;
    }

    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getAttributesBag(): ComponentAttributeBag
    {
        return new ComponentAttributeBag($this->getAttributes());
    }
}
