<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\LikeMode;
use PHPUnit\Framework\TestCase;

class LikeModeTest extends TestCase
{
    public function test_pattern_wraps_the_value_for_any(): void
    {
        $this->assertSame('%foo%', LikeMode::Any->pattern('foo'));
    }

    public function test_pattern_appends_a_wildcard_for_starts_with(): void
    {
        $this->assertSame('foo%', LikeMode::StartsWith->pattern('foo'));
    }

    public function test_pattern_prepends_a_wildcard_for_ends_with(): void
    {
        $this->assertSame('%foo', LikeMode::EndsWith->pattern('foo'));
    }

    public function test_pattern_escapes_special_like_characters_in_the_value_first(): void
    {
        $this->assertSame('%50\%\_off\\\\%', LikeMode::Any->pattern('50%_off\\'));
    }

    public function test_escape_adds_backslashes_before_percent_underscore_and_backslash(): void
    {
        // Input is the 8-char string 50%_off\ ; addcslashes() escapes '%', '_' and '\'
        // each with a leading backslash, so the trailing single backslash becomes two.
        $expected = addcslashes('50%_off\\', '%_\\');

        $this->assertSame($expected, LikeMode::escape('50%_off\\'));
    }

    public function test_escape_leaves_ordinary_characters_untouched(): void
    {
        $this->assertSame('hello world', LikeMode::escape('hello world'));
    }
}
