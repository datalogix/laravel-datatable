<?php

namespace Datalogix\DataTable\Tests\Support;

use TALLKit\TALLKit;

/**
 * The cells the package writes by hand (filter and summary rows) must carry exactly what tallkit gives its own
 * header and body cells, so the expectations come from tallkit itself instead of a copy of its attribute names.
 */
trait ComparesTallKitColumnAttributes
{
    protected function tallKitColumnAttributes(
        string $name,
        bool $toggleable = false,
        bool $hidden = false,
        ?string $sticky = null,
        bool $pinnable = false,
    ): array {
        return app(TALLKit::class)
            ->tableColumnAttributes($name, $toggleable, $hidden, $sticky, $pinnable)
            ->getAttributes();
    }

    /**
     * The full name tallkit gives a column data attribute ("column-key", "column-pinned"...).
     */
    protected function tallKitColumnAttributeName(string $attribute): string
    {
        foreach (array_keys($this->tallKitColumnAttributes('column', true, true, 'left', true)) as $name) {
            if (! str_starts_with($name, 'x-bind:') && str_ends_with($name, $attribute)) {
                return $name;
            }
        }

        $this->fail("tallkit gives a column no [{$attribute}] attribute.");
    }

    /**
     * A filter row cell as filterables.blade.php renders it.
     */
    protected function filterCellHtml(array $attributes): string
    {
        return '<td '.app(TALLKit::class)->attributesMerge(['class' => 'p-3 **:data-tallkit-label:sr-only **:data-tallkit-legend:sr-only'], $attributes).'>';
    }
}
