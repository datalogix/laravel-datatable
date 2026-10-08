<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\UpsertStrategy;
use PHPUnit\Framework\TestCase;

class UpsertStrategyTest extends TestCase
{
    public function test_it_exposes_the_two_expected_cases(): void
    {
        $names = array_map(fn (UpsertStrategy $case) => $case->name, UpsertStrategy::cases());

        $this->assertSame(['CreateOnly', 'Upsert'], $names);
        $this->assertNotSame(UpsertStrategy::CreateOnly, UpsertStrategy::Upsert);
    }
}
