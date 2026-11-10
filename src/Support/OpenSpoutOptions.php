<?php

namespace Datalogix\DataTable\Support;

use ReflectionProperty;

class OpenSpoutOptions
{
    /**
     * An openspout Options object with $values set: openspout 5 takes them in the constructor and keeps them
     * read-only, 4 has an empty constructor and the same names as properties to set.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $values
     * @return T
     */
    public static function make(string $class, array $values): object
    {
        if ($values !== [] && (new ReflectionProperty($class, array_key_first($values)))->isReadOnly()) {
            return new $class(...$values);
        }

        $options = new $class;

        foreach ($values as $name => $value) {
            $options->{$name} = $value;
        }

        return $options;
    }
}
