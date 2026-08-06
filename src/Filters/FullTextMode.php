<?php

namespace Datalogix\DataTable\Filters;

enum FullTextMode: string
{
    case Natural = 'natural';
    case Boolean = 'boolean';
    case NaturalWithExpansion = 'naturalWithExpansion';

    public function options(): array
    {
        return match ($this) {
            self::Natural => ['mode' => 'natural'],
            self::Boolean => ['mode' => 'boolean'],
            self::NaturalWithExpansion => ['mode' => 'natural', 'expanded' => true],
        };
    }
}
