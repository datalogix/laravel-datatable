<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Columns\UserColumn;
use Datalogix\DataTable\Tests\Support\RendersTallKitStubs;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserColumnPost extends Model
{
    protected $guarded = [];

    public function author(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }
}

uses(TestCase::class, RendersTallKitStubs::class);

test('a relation without a user is nobody not the row', function () {
    $column = UserColumn::make('author');
    $row = (new UserColumnPost)->setRelation('author', null);

    expect($column->getUser(null, $row))->toBeNull();
    expect(trim($column->build($row)))->toBe('');
});

test('a user given as an array is the user', function () {
    $user = ['name' => 'Ana'];

    expect(UserColumn::make('author')->getUser($user, ['author' => $user, 'title' => 'Hello']))->toBe($user);
});

test('a related user model exports its name', function () {
    $column = UserColumn::make('author');

    expect($column->exportValue(['author' => new UserColumnPost(['name' => 'Ada'])]))->toBe('Ada');
});

test('a user given as an array exports only its name', function () {
    $column = UserColumn::make('author');
    $row = ['author' => ['id' => 1, 'name' => 'Ana', 'email' => 'ana@example.com', 'api_token' => 'secret']];

    expect($column->exportValue($row))->toBe('Ana');
});

test('size and subtitle reach the profile', function () {
    $column = UserColumn::make('name')->size('sm')->subtitle(fn ($user, $row) => 'Role: '.$user['role']);
    $user = ['name' => 'Ada', 'role' => 'admin'];

    expect($column->getSize())->toBe('sm')
        ->and($column->getSubtitleProps($user, []))->toBe(['description' => 'Role: admin']);

    $html = $column->build(['author' => null, 'name' => 'Ada', 'role' => 'admin']);

    $this->assertStringContainsString('size="sm"', $html);
    $this->assertStringContainsString('description="Role: admin"', $html);
});

test('no subtitle leaves the email out too', function () {
    expect(UserColumn::make('name')->subtitle(false)->getSubtitleProps([], []))->toBe(['description' => '', 'show-email' => false])
        ->and(UserColumn::make('name')->getSubtitleProps([], []))->toBe([])
        ->and(UserColumn::make('name')->getSize())->toBeNull();
});

test('logo shows the avatar in tallkit logo mode', function () {
    $column = UserColumn::make('name')->logo();

    expect($column->isLogo())->toBeTrue()
        ->and(UserColumn::make('name')->logo()->logo(false)->isLogo())->toBeFalse();

    expect($column->build(['name' => 'Acme']))->toContain('logo="logo"');
});

test('without logo the avatar is cropped as before', function () {
    $column = UserColumn::make('name');

    expect($column->isLogo())->toBeFalse();

    expect($column->build(['name' => 'Acme']))->not->toContain('logo');
});
