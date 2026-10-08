<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Import\ImportConfiguration;
use Datalogix\DataTable\Import\RowValidator;
use Datalogix\DataTable\Tests\TestCase;

class RowValidatorTest extends TestCase
{
    public function test_it_returns_no_messages_when_the_configuration_has_no_fields(): void
    {
        $config = new ImportConfiguration;
        $validator = new RowValidator;

        $this->assertSame([], $validator->validate($config, ['title' => '']));
    }

    public function test_it_returns_no_messages_when_the_row_satisfies_every_rule(): void
    {
        $config = new ImportConfiguration;
        $config->field('title', fn ($field) => $field->required());

        $validator = new RowValidator;

        $this->assertSame([], $validator->validate($config, ['title' => 'Hello world']));
    }

    public function test_it_returns_messages_when_the_row_fails_at_least_one_rule(): void
    {
        $config = new ImportConfiguration;
        $config->field('title', fn ($field) => $field->required());

        $validator = new RowValidator;

        $messages = $validator->validate($config, ['title' => '']);

        $this->assertCount(1, $messages);
        $this->assertSame('The Title field is required.', $messages[0]);
    }

    public function test_messages_name_each_field_by_its_label(): void
    {
        $config = new ImportConfiguration;
        $config->field('first_name', fn ($field) => $field->required()->label('Nome'));

        $this->assertSame(['The Nome field is required.'], (new RowValidator)->validate($config, ['first_name' => '']));
    }

    public function test_the_rules_are_read_once_per_configuration(): void
    {
        $config = new ImportConfiguration;
        $config->field('title', fn ($field) => $field->required());

        $validator = new RowValidator;
        $validator->validate($config, ['title' => '']);

        // Changed after the first row: the import goes on with the rules it started with.
        $config->field('title', fn ($field) => $field->required(false));

        $this->assertCount(1, $validator->validate($config, ['title' => '']));

        $other = new ImportConfiguration;
        $other->field('title');

        $this->assertSame([], $validator->validate($other, ['title' => '']));
    }

    public function test_it_can_report_multiple_failing_fields(): void
    {
        $config = new ImportConfiguration;
        $config->field('title', fn ($field) => $field->required());
        $config->field('slug', fn ($field) => $field->required()->rules(['alpha']));

        $validator = new RowValidator;

        $messages = $validator->validate($config, ['title' => '', 'slug' => '123']);

        $this->assertCount(2, $messages);
    }
}
