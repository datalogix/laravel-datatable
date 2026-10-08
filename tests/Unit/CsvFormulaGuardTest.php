<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\CsvFormulaGuard;
use PHPUnit\Framework\TestCase;

class CsvFormulaGuardTest extends TestCase
{
    public function test_it_leaves_an_empty_string_untouched(): void
    {
        $this->assertSame('', CsvFormulaGuard::sanitize(''));
    }

    public function test_it_leaves_a_safe_value_untouched(): void
    {
        $this->assertSame('Hello world', CsvFormulaGuard::sanitize('Hello world'));
    }

    public function test_it_prefixes_values_that_start_with_a_formula_trigger_character(): void
    {
        $this->assertSame("'=SUM(A1:A2)", CsvFormulaGuard::sanitize('=SUM(A1:A2)'));
        $this->assertSame("'+1234567", CsvFormulaGuard::sanitize('+1234567'));
        $this->assertSame("'-1234567", CsvFormulaGuard::sanitize('-1234567'));
        $this->assertSame("'@example.com", CsvFormulaGuard::sanitize('@example.com'));
        $this->assertSame("'\tTabbed", CsvFormulaGuard::sanitize("\tTabbed"));
        $this->assertSame("'\rCarriage", CsvFormulaGuard::sanitize("\rCarriage"));
    }
}
