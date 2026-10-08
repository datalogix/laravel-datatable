<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\Tests\TestCase;
use ReflectionProperty;

class UserColumnTest extends TestCase
{
    public function test_configure_sets_the_user_view(): void
    {
        $column = UserColumn::make('name');

        $property = new ReflectionProperty($column, 'view');

        $this->assertSame('datatable::columns.user', $property->getValue($column));
    }

    public function test_build_renders_without_throwing(): void
    {
        $column = UserColumn::make('name');

        $html = $column->build(['name' => 'Bob']);

        $this->assertStringContainsString('tk:avatar.profile', $html);
    }
}
