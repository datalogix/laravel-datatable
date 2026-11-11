<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\NumberFormat;
use Datalogix\DataTable\Tests\Support\OverrideFlags;
use Datalogix\DataTable\Tests\TestCase;
use NumberFormatter;

class NumberFormatTest extends TestCase
{
    public function test_decimal_and_count_follow_the_app_locale(): void
    {
        app()->setLocale('pt_BR');

        $this->assertSame('1.234,57', NumberFormat::decimal(1234.567, 2));
        $this->assertSame('0', NumberFormat::decimal(-0.001, 2));
        $this->assertSame('1.234', NumberFormat::count(1234));
        $this->assertSame([',', '.'], NumberFormat::separators());
    }

    public function test_the_configured_separators_win_over_the_locale(): void
    {
        config(['datatable.number.decimal_separator' => '|', 'datatable.number.thousands_separator' => ' ']);

        $this->assertSame('1 234|5', NumberFormat::decimal(1234.5, 2));
        $this->assertSame('1 234', NumberFormat::count(1234));
        $this->assertSame(['|', ' '], NumberFormat::separators());
    }

    public function test_without_intl_it_falls_back_to_number_format(): void
    {
        OverrideFlags::$unavailableClasses = [NumberFormatter::class];

        try {
            $this->assertNull(NumberFormat::formatter());
            $this->assertSame('1,234.5', NumberFormat::decimal(1234.5, 2));
            $this->assertSame('1234', NumberFormat::count(1234));
            $this->assertSame(['.', ','], NumberFormat::separators());

            config(['datatable.number.decimal_separator' => ',', 'datatable.number.thousands_separator' => '.']);

            $this->assertSame('1.234,5', NumberFormat::decimal(1234.5, 2));
            $this->assertSame('1.234', NumberFormat::count(1234));
        } finally {
            OverrideFlags::$unavailableClasses = [];
        }
    }
}
