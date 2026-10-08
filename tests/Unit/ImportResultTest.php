<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportResult;
use PHPUnit\Framework\TestCase;

class ImportResultTest extends TestCase
{
    public function test_it_defaults_every_counter_to_zero(): void
    {
        $result = new ImportResult;

        $this->assertSame(0, $result->processed);
        $this->assertSame(0, $result->created);
        $this->assertSame(0, $result->updated);
        $this->assertSame(0, $result->errorCount);
        $this->assertFalse($result->hasErrors());
    }

    public function test_with_chunk_returns_a_new_instance_with_accumulated_sums(): void
    {
        $original = new ImportResult(processed: 2, created: 1, updated: 1, errorCount: 0);

        $next = $original->withChunk(processed: 3, created: 1, updated: 1, errorCount: 1);

        $this->assertNotSame($original, $next);

        // The original instance is untouched (immutability).
        $this->assertSame(2, $original->processed);
        $this->assertSame(1, $original->created);
        $this->assertSame(1, $original->updated);
        $this->assertSame(0, $original->errorCount);

        $this->assertSame(5, $next->processed);
        $this->assertSame(2, $next->created);
        $this->assertSame(2, $next->updated);
        $this->assertSame(1, $next->errorCount);
    }

    public function test_has_errors_is_false_at_the_zero_boundary(): void
    {
        $result = new ImportResult(errorCount: 0);

        $this->assertFalse($result->hasErrors());
    }

    public function test_has_errors_is_true_as_soon_as_one_error_is_recorded(): void
    {
        $result = new ImportResult(errorCount: 1);

        $this->assertTrue($result->hasErrors());
    }
}
