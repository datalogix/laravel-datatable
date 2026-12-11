<?php

namespace Datalogix\DataTable\Support;

use Illuminate\Support\Str;

final class Label
{
    /**
     * The label a column, filter, action or import field gets when none is given, the same for all of them:
     * "author.first_name" is "Author First Name".
     */
    public static function fromName(string $name): string
    {
        return Str::headline(str_replace(['.', '_', '*'], ' ', $name));
    }
}
