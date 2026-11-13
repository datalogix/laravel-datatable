<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\FullTextMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FullTextModeTest extends TestCase
{
    #[DataProvider('modes')]
    public function test_options_name_the_mode_for_where_full_text(FullTextMode $mode, array $expected): void
    {
        $this->assertSame($expected, $mode->options());
    }

    public static function modes(): array
    {
        return [
            'natural' => [FullTextMode::Natural, ['mode' => 'natural']],
            'boolean' => [FullTextMode::Boolean, ['mode' => 'boolean']],
            'natural with expansion' => [FullTextMode::NaturalWithExpansion, ['mode' => 'natural', 'expanded' => true]],
        ];
    }
}
