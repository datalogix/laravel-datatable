<?php

namespace Datalogix\DataTable\Support;

use Datalogix\DataTable\DataTableBuilder;
use Livewire\Attributes\Computed;
use LogicException;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;

class DataTableBuilderResolver
{
    public static function resolve(object $component, string $key): DataTableBuilder
    {
        try {
            $method = (new ReflectionClass($component))->getMethod($key);
        } catch (ReflectionException) {
            throw new LogicException("Livewire data table [{$key}] is not defined on the component.");
        }

        // PHP finds a method whatever its case, but a #[Computed] one is read as a property, which isn't.
        if ($method->getName() !== $key) {
            throw new LogicException("Livewire data table [{$key}] is not defined on the component.");
        }

        // $key comes from the browser, and the method runs before its result can be checked: without this,
        // any public method could be run through it, lifecycle hooks like mount() that Livewire itself
        // never lets the browser call included.
        if (! static::returnsBuilder($method)) {
            throw new LogicException("Livewire data table [{$key}] must be a public method without required parameters declaring a DataTableBuilder return type.");
        }

        // The declared return type makes PHP itself guarantee a DataTableBuilder comes back.
        return $method->getAttributes(Computed::class) !== []
            ? $component->{$key}
            : $component->{$key}();
    }

    protected static function returnsBuilder(ReflectionMethod $method): bool
    {
        $type = $method->getReturnType();

        return $method->isPublic()
            && ! $method->isStatic()
            // Called with no arguments: tableFor(string $type) would be an ArgumentCountError, not this refusal.
            && $method->getNumberOfRequiredParameters() === 0
            && $type instanceof ReflectionNamedType
            && ! $type->isBuiltin()
            // ?DataTableBuilder would let null through to a TypeError further on.
            && ! $type->allowsNull()
            && is_a($type->getName(), DataTableBuilder::class, true);
    }
}
