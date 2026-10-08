<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Filters\FullTextMode;
use PHPUnit\Framework\TestCase;

class FullTextModeTest extends TestCase
{
    public function test_options_for_natural(): void
    {
        $this->assertSame(['mode' => 'natural'], FullTextMode::Natural->options());
    }

    public function test_options_for_boolean(): void
    {
        $this->assertSame(['mode' => 'boolean'], FullTextMode::Boolean->options());
    }

    public function test_options_for_natural_with_expansion(): void
    {
        $this->assertSame(['mode' => 'natural', 'expanded' => true], FullTextMode::NaturalWithExpansion->options());
    }

    public function test_try_from_resolves_the_expected_cases(): void
    {
        $this->assertSame(FullTextMode::Natural, FullTextMode::tryFrom('natural'));
        $this->assertSame(FullTextMode::Boolean, FullTextMode::tryFrom('boolean'));
        $this->assertSame(FullTextMode::NaturalWithExpansion, FullTextMode::tryFrom('naturalWithExpansion'));
        $this->assertNull(FullTextMode::tryFrom('bogus'));
    }
}
