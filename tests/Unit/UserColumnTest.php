<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ReflectionProperty;

class UserColumnPost extends Model
{
    protected $guarded = [];

    public function author(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }
}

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

    public function test_the_row_is_the_user_when_the_column_names_one_of_its_attributes(): void
    {
        $column = UserColumn::make('name');
        $row = new UserColumnPost(['name' => 'Ada']);

        $this->assertSame($row, $column->user('Ada', $row));
    }

    public function test_a_relation_without_a_user_is_nobody_not_the_row(): void
    {
        $column = UserColumn::make('author');
        $row = (new UserColumnPost)->setRelation('author', null);

        $this->assertNull($column->user(null, $row));
        $this->assertSame('', trim($column->build($row)));
    }

    public function test_a_user_given_as_an_array_exports_only_its_name(): void
    {
        $column = UserColumn::make('author');
        $row = ['author' => ['id' => 1, 'name' => 'Ana', 'email' => 'ana@example.com', 'api_token' => 'secret']];

        $this->assertSame('Ana', $column->exportValue($row));
    }
}
