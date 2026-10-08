<?php

namespace Datalogix\DataTable\Support;

use InvalidArgumentException;

class DefinitionResolver
{
    /**
     * The definition object: given as is, or made from its class name through the container.
     *
     * @template T of object
     *
     * @param  class-string<T>  $interface
     * @return T
     */
    public static function resolve(object|string $definition, string $interface): object
    {
        $instance = is_string($definition) ? app($definition) : $definition;

        if (! $instance instanceof $interface) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must implement [%s].',
                is_string($definition) ? $definition : $definition::class,
                $interface,
            ));
        }

        return $instance;
    }
}
