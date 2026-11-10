<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Queue\SerializesAndRestoresModelIdentifiers;
use ReflectionClass;

/**
 * The public component properties a queued export/import gets back before it builds the table (withMountState()).
 * A model or a collection of models goes as its identifier, like a job's own properties: the job's payload would
 * otherwise carry the whole model, its hidden attributes too, and the worker would get a stale copy of it.
 *
 * @phpstan-consistent-constructor
 */
class MountStateSnapshot
{
    use SerializesAndRestoresModelIdentifiers;

    /**
     * @param  array<int, string>  $properties
     * @return array<string, mixed>
     */
    public static function capture(object $component, array $properties): array
    {
        $snapshot = new static;
        $state = [];

        foreach ($properties as $property) {
            if (static::isPublicProperty($component, $property)) {
                $state[$property] = $snapshot->getSerializedPropertyValue($component->{$property});
            }
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    public static function replay(object $component, array $state): void
    {
        $snapshot = new static;

        foreach ($state as $property => $value) {
            if (static::isPublicProperty($component, $property)) {
                $component->{$property} = $snapshot->getRestoredPropertyValue($value);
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
