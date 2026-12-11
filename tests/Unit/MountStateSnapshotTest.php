<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\MountStateSnapshot;

class MountStateSnapshotObject
{
    public string $title = 'default title';

    public int $page = 1;

    protected string $protectedSecret = 'protected default';

    private string $privateSecret = 'private default';

    public function getProtectedSecret(): string
    {
        return $this->protectedSecret;
    }

    public function getPrivateSecret(): string
    {
        return $this->privateSecret;
    }
}

test('it captures only the requested public properties', function () {
    $object = new MountStateSnapshotObject;
    $object->title = 'captured title';
    $object->page = 3;

    $snapshot = MountStateSnapshot::capture($object, ['title', 'page']);

    expect($snapshot)->toBe(['title' => 'captured title', 'page' => 3]);
});

test('it silently skips a property that does not exist at all', function () {
    $object = new MountStateSnapshotObject;

    $snapshot = MountStateSnapshot::capture($object, ['title', 'thisPropertyDoesNotExist']);

    expect($snapshot)->toBe(['title' => 'default title']);
    $this->assertArrayNotHasKey('thisPropertyDoesNotExist', $snapshot);
});

test('it silently skips protected and private properties', function () {
    $object = new MountStateSnapshotObject;

    $snapshot = MountStateSnapshot::capture($object, ['title', 'protectedSecret', 'privateSecret']);

    expect($snapshot)->toBe(['title' => 'default title']);
    $this->assertArrayNotHasKey('protectedSecret', $snapshot);
    $this->assertArrayNotHasKey('privateSecret', $snapshot);
});

test('it replays only the requested public properties back onto the object', function () {
    $object = new MountStateSnapshotObject;

    MountStateSnapshot::replay($object, ['title' => 'replayed title', 'page' => 7]);

    expect($object->title)->toBe('replayed title');
    expect($object->page)->toBe(7);
});

test('replay silently skips a property that does not exist at all', function () {
    $object = new MountStateSnapshotObject;

    MountStateSnapshot::replay($object, ['thisPropertyDoesNotExist' => 'value']);

    expect(property_exists($object, 'thisPropertyDoesNotExist'))->toBeFalse();
});

test('replay silently skips protected and private properties leaving them unchanged', function () {
    $object = new MountStateSnapshotObject;

    MountStateSnapshot::replay($object, [
        'protectedSecret' => 'attempted overwrite',
        'privateSecret' => 'attempted overwrite',
    ]);

    expect($object->getProtectedSecret())->toBe('protected default');
    expect($object->getPrivateSecret())->toBe('private default');
});
