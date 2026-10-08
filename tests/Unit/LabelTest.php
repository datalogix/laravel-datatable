<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Actions\Action;
use Datalogix\DataTable\Columns\TextColumn;
use Datalogix\DataTable\Filters\InputFilter;
use Datalogix\DataTable\Import\ImportField;
use Datalogix\DataTable\Support\Label;
use Datalogix\DataTable\Tests\TestCase;

class LabelTest extends TestCase
{
    public function test_dots_underscores_and_wildcards_all_become_spaces(): void
    {
        $this->assertSame('Author First Name', Label::fromName('author.first_name'));
        $this->assertSame('Tags Name', Label::fromName('tags.*.name'));
        $this->assertSame('Created At', Label::fromName('createdAt'));
    }

    public function test_columns_filters_actions_and_import_fields_get_the_same_label_from_the_same_name(): void
    {
        $this->assertSame([
            'Author First Name',
            'Author First Name',
            'Author First Name',
            'Author First Name',
        ], [
            TextColumn::make('author.first_name')->getLabel(),
            InputFilter::make('author.first_name')->getLabel(),
            Action::make('author.first_name')->getLabel(),
            ImportField::make('author.first_name')->getLabel(),
        ]);
    }
}
