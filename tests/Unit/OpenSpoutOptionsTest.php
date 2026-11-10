<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\OpenSpoutOptions;
use OpenSpout\Reader\XLSX\Options as ReaderOptions;
use OpenSpout\Writer\XLSX\Options as WriterOptions;
use PHPUnit\Framework\TestCase;

class OpenSpoutOptionsTest extends TestCase
{
    public function test_read_only_options_are_given_to_the_constructor_as_openspout_5_takes_them(): void
    {
        $options = OpenSpoutOptions::make(ReadOnlyOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

        $this->assertTrue($options->SHOULD_PRESERVE_EMPTY_ROWS);
        $this->assertFalse($options->SHOULD_FORMAT_DATES);
    }

    public function test_writable_options_are_set_as_properties_as_openspout_4_has_them(): void
    {
        $options = OpenSpoutOptions::make(WritableOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

        $this->assertTrue($options->SHOULD_PRESERVE_EMPTY_ROWS);
        $this->assertFalse($options->SHOULD_FORMAT_DATES);
    }

    public function test_the_installed_openspout_takes_the_options_the_package_sets(): void
    {
        $writer = OpenSpoutOptions::make(WriterOptions::class, ['SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY' => false]);
        $reader = OpenSpoutOptions::make(ReaderOptions::class, ['SHOULD_PRESERVE_EMPTY_ROWS' => true]);

        $this->assertFalse($writer->SHOULD_CREATE_NEW_SHEETS_AUTOMATICALLY);
        $this->assertTrue($reader->SHOULD_PRESERVE_EMPTY_ROWS);
    }
}

final class ReadOnlyOptions
{
    public function __construct(
        public readonly bool $SHOULD_FORMAT_DATES = false,
        public readonly bool $SHOULD_PRESERVE_EMPTY_ROWS = false,
    ) {}
}

final class WritableOptions
{
    public bool $SHOULD_FORMAT_DATES = false;

    public bool $SHOULD_PRESERVE_EMPTY_ROWS = false;
}
