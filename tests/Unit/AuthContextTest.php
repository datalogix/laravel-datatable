<?php

namespace Datalogix\DataTable\Tests\Unit;

use Datalogix\DataTable\Support\AuthContext;
use Datalogix\DataTable\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

uses(TestCase::class);

beforeEach(function () {
    Schema::create('users', function ($table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);
});

function createUser(string $name): User
{
    return User::forceCreate(['name' => $name]);
}

test('capture returns null for a guest', function () {
    expect(AuthContext::capture())->toBeNull();
});

test('capture returns the default guard and the user id', function () {
    $user = createUser('Ada');

    $this->actingAs($user);

    expect(AuthContext::capture())->toBe(['guard' => 'web', 'id' => $user->id]);
});

test('capture follows the guard the request is using', function () {
    $user = createUser('Ada');

    $this->actingAs($user, 'admin');

    expect(AuthContext::capture())->toBe(['guard' => 'admin', 'id' => $user->id]);
});

test('capture finds the user of another configured guard when the default one has none', function () {
    $user = createUser('Ada');

    Auth::guard('admin')->setUser($user);

    expect(Auth::getDefaultDriver())->toBe('web');
    expect(AuthContext::capture())->toBe(['guard' => 'admin', 'id' => $user->id]);
});

test('capture prefers the guard the request uses', function () {
    $ada = createUser('Ada');
    $grace = createUser('Grace');

    Auth::guard('web')->setUser($ada);
    Auth::guard('admin')->setUser($grace);
    Auth::shouldUse('admin');

    expect(AuthContext::capture())->toBe(['guard' => 'admin', 'id' => $grace->id]);
});

test('capture skips a guard whose driver does not exist', function () {
    config(['auth.guards' => ['missing' => ['driver' => 'no-such-driver', 'provider' => 'users'], ...config('auth.guards')]]);

    $user = createUser('Ada');
    Auth::guard('admin')->setUser($user);

    expect(AuthContext::capture())->toBe(['guard' => 'admin', 'id' => $user->id]);
});

test('acting as without a context just runs the callback as a guest', function () {
    $result = AuthContext::actingAs(null, fn () => [auth()->check(), 'done']);

    expect($result)->toBe([false, 'done']);
});

test('acting as logs the user in only while the callback runs', function () {
    $user = createUser('Ada');

    $seen = AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => auth()->user()?->name);

    expect($seen)->toBe('Ada');
    expect(Auth::guard('web')->hasUser())->toBeFalse();
});

test('acting as switches to the captured guard and back', function () {
    $user = createUser('Ada');

    $seen = AuthContext::actingAs(['guard' => 'admin', 'id' => $user->id], fn () => [Auth::getDefaultDriver(), auth()->user()?->name]);

    expect($seen)->toBe(['admin', 'Ada']);
    expect(Auth::getDefaultDriver())->toBe('web');
    expect(Auth::guard('admin')->hasUser())->toBeFalse();
});

test('acting as puts back a user who was already logged in', function () {
    $previous = createUser('Grace');
    $user = createUser('Ada');

    $this->actingAs($previous);

    AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => null);

    expect(Auth::guard('web')->id())->toBe($previous->id);
});

test('acting as restores the guard even when the callback throws', function () {
    $user = createUser('Ada');

    try {
        AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => throw new RuntimeException('boom'));
        $this->fail('The exception should have been rethrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('boom');
    }

    expect(Auth::guard('web')->hasUser())->toBeFalse();
});

test('acting as on one guard leaves another guards user alone', function () {
    $ada = createUser('Ada');
    $grace = createUser('Grace');

    Auth::guard('admin')->setUser($grace);

    AuthContext::actingAs(['guard' => 'web', 'id' => $ada->id], fn () => null);

    expect(Auth::guard('admin')->id())->toBe($grace->id);
    expect(Auth::guard('web')->hasUser())->toBeFalse();
});

test('acting as puts back the previous user even when the callback throws', function () {
    $ada = createUser('Ada');
    $grace = createUser('Grace');

    $this->actingAs($grace, 'admin');

    try {
        AuthContext::actingAs(['guard' => 'web', 'id' => $ada->id], fn () => throw new RuntimeException('boom'));
        $this->fail('The exception should have been rethrown.');
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('boom');
    }

    expect(Auth::getDefaultDriver())->toBe('admin');
    expect(Auth::id())->toBe($grace->id);
});

test('acting as fails when the user no longer exists', function () {
    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('The user who started this job no longer exists.');

    AuthContext::actingAs(['guard' => 'web', 'id' => 999], fn () => null);
});

test('acting as fails when the guard has no user provider', function () {
    config(['auth.guards.orphan' => ['driver' => 'session', 'provider' => 'missing']]);

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('The [orphan] guard has no user provider to find who started this job.');

    AuthContext::actingAs(['guard' => 'orphan', 'id' => 1], fn () => null);
});

test('acting as logs the user out of a guard without forget user', function () {
    $user = createUser('Ada');

    Auth::extend('bare', fn () => new class implements Guard
    {
        public ?Authenticatable $current = null;

        public function check()
        {
            return $this->current instanceof Authenticatable;
        }

        public function guest()
        {
            return ! $this->current instanceof Authenticatable;
        }

        public function user()
        {
            return $this->current;
        }

        public function id()
        {
            return $this->current?->getAuthIdentifier();
        }

        public function validate(array $credentials = [])
        {
            return false;
        }

        public function hasUser()
        {
            return $this->current instanceof Authenticatable;
        }

        public function setUser(Authenticatable $user)
        {
            $this->current = $user;

            return $this;
        }
    });
    config(['auth.guards.bare' => ['driver' => 'bare', 'provider' => 'users']]);

    $seen = AuthContext::actingAs(['guard' => 'bare', 'id' => $user->id], fn () => auth()->user()?->name);

    expect($seen)->toBe('Ada');
    expect(Auth::guard('bare')->hasUser())->toBeFalse();
});
