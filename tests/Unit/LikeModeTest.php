<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\LikeMode;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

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

    public function test_wildcards_returns_both_sides_for_any(): void
    {
        $this->assertSame([true, true], LikeMode::Any->wildcards());
    }

    public function test_wildcards_returns_only_the_end_side_for_starts_with(): void
    {
        $this->assertSame([false, true], LikeMode::StartsWith->wildcards());
    }

    public function test_wildcards_returns_only_the_start_side_for_ends_with(): void
    {
        $this->assertSame([true, false], LikeMode::EndsWith->wildcards());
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

    public function test_where_like_macro_available_is_false_by_default(): void
    {
        $this->assertFalse(LikeMode::whereLikeMacroAvailable());
    }

    public function test_where_like_macro_available_is_true_once_the_macro_is_registered(): void
    {
        // Builder::macro() registers a GLOBAL macro. Back up and restore the
        // registry via reflection so this doesn't leak into any other test.
        $property = new ReflectionProperty(Builder::class, 'macros');
        $original = $property->getValue();

        try {
            Builder::macro('whereLike', function () {
                return $this;
            });

            $this->assertTrue(LikeMode::whereLikeMacroAvailable());
        } finally {
            $property->setValue(null, $original);
        }

        $this->assertFalse(LikeMode::whereLikeMacroAvailable());
    }
}
