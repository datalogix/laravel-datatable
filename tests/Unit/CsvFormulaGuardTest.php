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
        $this->assertSame("'+1+2", CsvFormulaGuard::sanitize('+1+2'));
        $this->assertSame("'-1+2", CsvFormulaGuard::sanitize('-1+2'));
        $this->assertSame("'-0x1", CsvFormulaGuard::sanitize('-0x1'));
        $this->assertSame("'@example.com", CsvFormulaGuard::sanitize('@example.com'));
        $this->assertSame("'\tTabbed", CsvFormulaGuard::sanitize("\tTabbed"));
        $this->assertSame("'\rCarriage", CsvFormulaGuard::sanitize("\rCarriage"));
    }

    public function test_it_leaves_numeric_text_alone_since_it_is_no_formula(): void
    {
        // An apostrophe would come back with the value when the file is imported again.
        $this->assertSame('+5511999999999', CsvFormulaGuard::sanitize('+5511999999999'));
        $this->assertSame('-0012', CsvFormulaGuard::sanitize('-0012'));
        $this->assertSame('-12.50', CsvFormulaGuard::sanitize('-12.50'));
    }

    public function test_sanitize_row_guards_strings_and_leaves_other_values_alone(): void
    {
        $this->assertSame(
            ["'=cmd", 'safe', -12.5, -3, null, true],
            CsvFormulaGuard::sanitizeRow(['=cmd', 'safe', -12.5, -3, null, true]),
        );
    }
}
