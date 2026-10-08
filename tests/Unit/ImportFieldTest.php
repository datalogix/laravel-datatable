<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportField;
use PHPUnit\Framework\TestCase;

class ImportFieldTest extends TestCase
{
    public function test_label_defaults_to_a_headline_version_of_the_field_name(): void
    {
        $field = ImportField::make('is_admin');

        $this->assertSame('Is Admin', $field->getLabel());
    }

    public function test_label_defaults_to_a_headline_version_when_the_name_contains_dots(): void
    {
        $field = ImportField::make('user.full_name');

        $this->assertSame('User Full Name', $field->getLabel());
    }

    public function test_an_explicit_label_overrides_the_default(): void
    {
        $field = ImportField::make('title')->label('Post Title');

        $this->assertSame('Post Title', $field->getLabel());
    }

    public function test_required_toggles_the_first_validation_rule(): void
    {
        $field = ImportField::make('title')->required();

        $this->assertTrue($field->isRequired());
        $this->assertSame(['required'], $field->validationRules());
    }

    public function test_required_can_be_toggled_off_explicitly(): void
    {
        $field = ImportField::make('title')->required()->required(false);

        $this->assertFalse($field->isRequired());
        $this->assertSame(['nullable'], $field->validationRules());
    }

    public function test_it_defaults_to_not_required(): void
    {
        $field = ImportField::make('title');

        $this->assertFalse($field->isRequired());
        $this->assertSame(['nullable'], $field->validationRules());
    }

    public function test_custom_rules_are_appended_after_the_synthesized_required_or_nullable_rule(): void
    {
        $field = ImportField::make('title')->required()->rules(['max:10', 'string']);

        $this->assertSame(['required', 'max:10', 'string'], $field->validationRules());
    }

    public function test_custom_rules_are_appended_when_not_required_too(): void
    {
        $field = ImportField::make('title')->rules(['max:10']);

        $this->assertSame(['nullable', 'max:10'], $field->validationRules());
    }

    public function test_a_custom_caster_replaces_the_default_casting_logic(): void
    {
        $field = ImportField::make('title')->castUsing(fn ($value) => strtoupper((string) $value));

        $this->assertSame('HELLO', $field->cast('hello'));
        $this->assertSame('', $field->cast(''));
    }

    public function test_default_casting_turns_empty_string_into_null(): void
    {
        $field = ImportField::make('title');

        $this->assertNull($field->cast(''));
    }

    public function test_default_casting_passes_other_values_through_unchanged(): void
    {
        $field = ImportField::make('title');

        $this->assertSame('0', $field->cast('0'));
        $this->assertSame(0, $field->cast(0));
        $this->assertFalse($field->cast(false));
        $this->assertSame('hello', $field->cast('hello'));
        $this->assertNull($field->cast(null));
    }

    public function test_name_returns_the_original_field_name(): void
    {
        $field = ImportField::make('title');

        $this->assertSame('title', $field->name());
    }

    public function test_the_column_caster_reads_a_value_back_unless_cast_using_replaces_it(): void
    {
        $field = ImportField::make('price')->castFromColumn(fn ($value) => "read {$value}");

        $this->assertSame('read 1', $field->cast('1'));
        $this->assertNull($field->cast(''));
        $this->assertSame('own 1', $field->castUsing(fn ($value) => "own {$value}")->cast('1'));
    }
}
