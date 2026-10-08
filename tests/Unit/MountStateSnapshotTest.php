<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\MountStateSnapshot;
use PHPUnit\Framework\TestCase;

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

class MountStateSnapshotTest extends TestCase
{
    public function test_it_captures_only_the_requested_public_properties(): void
    {
        $object = new MountStateSnapshotObject;
        $object->title = 'captured title';
        $object->page = 3;

        $snapshot = MountStateSnapshot::capture($object, ['title', 'page']);

        $this->assertSame(['title' => 'captured title', 'page' => 3], $snapshot);
    }

    public function test_it_silently_skips_a_property_that_does_not_exist_at_all(): void
    {
        $object = new MountStateSnapshotObject;

        $snapshot = MountStateSnapshot::capture($object, ['title', 'thisPropertyDoesNotExist']);

        $this->assertSame(['title' => 'default title'], $snapshot);
        $this->assertArrayNotHasKey('thisPropertyDoesNotExist', $snapshot);
    }

    public function test_it_silently_skips_protected_and_private_properties(): void
    {
        $object = new MountStateSnapshotObject;

        $snapshot = MountStateSnapshot::capture($object, ['title', 'protectedSecret', 'privateSecret']);

        $this->assertSame(['title' => 'default title'], $snapshot);
        $this->assertArrayNotHasKey('protectedSecret', $snapshot);
        $this->assertArrayNotHasKey('privateSecret', $snapshot);
    }

    public function test_it_replays_only_the_requested_public_properties_back_onto_the_object(): void
    {
        $object = new MountStateSnapshotObject;

        MountStateSnapshot::replay($object, ['title' => 'replayed title', 'page' => 7]);

        $this->assertSame('replayed title', $object->title);
        $this->assertSame(7, $object->page);
    }

    public function test_replay_silently_skips_a_property_that_does_not_exist_at_all(): void
    {
        $object = new MountStateSnapshotObject;

        MountStateSnapshot::replay($object, ['thisPropertyDoesNotExist' => 'value']);

        $this->assertFalse(property_exists($object, 'thisPropertyDoesNotExist'));
    }

    public function test_replay_silently_skips_protected_and_private_properties_leaving_them_unchanged(): void
    {
        $object = new MountStateSnapshotObject;

        MountStateSnapshot::replay($object, [
            'protectedSecret' => 'attempted overwrite',
            'privateSecret' => 'attempted overwrite',
        ]);

        $this->assertSame('protected default', $object->getProtectedSecret());
        $this->assertSame('private default', $object->getPrivateSecret());
    }

    public function test_capture_and_replay_round_trip_correctly_across_two_object_instances(): void
    {
        $source = new MountStateSnapshotObject;
        $source->title = 'round trip title';
        $source->page = 42;

        $snapshot = MountStateSnapshot::capture($source, ['title', 'page']);

        $destination = new MountStateSnapshotObject;
        MountStateSnapshot::replay($destination, $snapshot);

        $this->assertSame('round trip title', $destination->title);
        $this->assertSame(42, $destination->page);
    }
}
