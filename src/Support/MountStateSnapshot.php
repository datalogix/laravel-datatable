<?php

namespace Datalogix\DataTable\Support;

use ReflectionClass;

class MountStateSnapshot
{
    public static function capture(object $component, array $properties): array
    {
        $state = [];

        foreach ($properties as $property) {
            if (self::isPublicProperty($component, $property)) {
                $state[$property] = $component->{$property};
            }
        }

        return $state;
    }

    public static function replay(object $component, array $state): void
    {
        foreach ($state as $property => $value) {
            if (self::isPublicProperty($component, $property)) {
                $component->{$property} = $value;
            }
        }
    }

    protected static function isPublicProperty(object $component, string $property): bool
    {
        if (! property_exists($component, $property)) {
            return false;
        }

        return (new ReflectionClass($component))->getProperty($property)->isPublic();
    }
}
