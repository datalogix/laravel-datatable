<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ColumnMapping;
use PHPUnit\Framework\TestCase;

class ColumnMappingTest extends TestCase
{
    public function test_it_only_maps_to_allowed_fields(): void
    {
        $mapping = new ColumnMapping(
            mapping: ['Name' => 'title', 'Is Admin' => 'is_admin'],
            allowedFields: ['title'],
        );

        $mapped = $mapping->mapRow(['Name' => 'Hello', 'Is Admin' => '1']);

        $this->assertSame(['title' => 'Hello'], $mapped);
        $this->assertSame(['title'], $mapping->mappedFields());
    }

    public function test_it_ignores_fields_when_nothing_is_registered(): void
    {
        $mapping = new ColumnMapping(
            mapping: ['Name' => 'title'],
            allowedFields: [],
        );

        $this->assertSame([], $mapping->mapRow(['Name' => 'Hello']));
        $this->assertSame([], $mapping->mappedFields());
    }

    public function test_it_detects_duplicate_targets(): void
    {
        $mapping = new ColumnMapping(
            mapping: ['First Name' => 'title', 'Second Name' => 'title'],
            allowedFields: ['title'],
        );

        $this->assertSame(['title'], $mapping->duplicateTargets());
    }

    public function test_it_treats_ignore_as_no_mapping(): void
    {
        $mapping = new ColumnMapping(
            mapping: ['Name' => ''],
            allowedFields: ['title'],
        );

        $this->assertNull($mapping->fieldFor('Name'));
    }

    public function test_to_array_returns_the_raw_mapping_as_given(): void
    {
        $mapping = new ColumnMapping(
            mapping: ['Name' => 'title', 'Is Admin' => ''],
            allowedFields: ['title'],
        );

        $this->assertSame(['Name' => 'title', 'Is Admin' => ''], $mapping->toArray());
    }

    public function test_it_handles_purely_numeric_looking_headers_as_strings(): void
    {
        // PHP normalizes numeric string array keys to integers, so a header row
        // like ["1", "2"] (e.g. from a spreadsheet with numeric-looking column
        // names) ends up with int keys in $mapping. fieldFor()/mapRow() must
        // still resolve them correctly when looked up as strings.
        $mapping = new ColumnMapping(
            mapping: ['1' => 'title', '2' => 'is_admin'],
            allowedFields: ['title', 'is_admin'],
        );

        $this->assertSame('title', $mapping->fieldFor('1'));
        $this->assertSame(['title', 'is_admin'], $mapping->mappedFields());

        $mapped = $mapping->mapRow(['1' => 'Hello', '2' => '1']);

        $this->assertSame(['title' => 'Hello', 'is_admin' => '1'], $mapped);
    }
}
