<?php

namespace Datalogix\DataTable\Tests\Support;

use Illuminate\View\ComponentAttributeBag;

/**
 * Stands in for tallkit's TALLKit facade, which the package's views call but which isn't installed here (see
 * RendersTallKitStubs for the tk: tags). Only what the views use, mirroring tallkit's own implementation in
 * TALLKit\Concerns\InteractsWithAttributes: keep the two alike.
 */
class TallKitFacadeStub
{
    public static function attributesMerge(array|ComponentAttributeBag|null ...$sets): ComponentAttributeBag
    {
        $attributes = null;

        foreach ($sets as $set) {
            if ($set === null) {
                continue;
            }

            $values = array_filter(
                $set instanceof ComponentAttributeBag ? $set->getAttributes() : $set,
                static fn (mixed $value): bool => $value !== null,
            );

            // The first set is taken as it is: merge() would rewrite a lone "style" (order, trailing ";").
            $attributes = $attributes === null
                ? new ComponentAttributeBag($values)
                : (new ComponentAttributeBag($values))->merge($attributes->getAttributes(), escape: false);
        }

        return $attributes ?? new ComponentAttributeBag;
    }
}
