<?php

namespace Datalogix\DataTable\Filters;

use Illuminate\Database\Eloquent\Builder;

enum LikeMode: string
{
    case Any = 'any';
    case StartsWith = 'startsWith';
    case EndsWith = 'endsWith';

    public function pattern(string $value): string
    {
        $value = self::escape($value);

        return match ($this) {
            self::StartsWith => "{$value}%",
            self::EndsWith => "%{$value}",
            self::Any => "%{$value}%",
        };
    }

    public function wildcards(): array
    {
        return match ($this) {
            self::Any => [true, true],
            self::StartsWith => [false, true],
            self::EndsWith => [true, false],
        };
    }

    public static function escape(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    public static function whereLikeMacroAvailable(): bool
    {
        return Builder::hasGlobalMacro('whereLike');
    }
}
