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

class AuthContextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function ($table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        config(['auth.guards.admin' => ['driver' => 'session', 'provider' => 'users']]);
    }

    protected function createUser(string $name): User
    {
        return User::forceCreate(['name' => $name]);
    }

    public function test_capture_returns_null_for_a_guest(): void
    {
        $this->assertNull(AuthContext::capture());
    }

    public function test_capture_returns_the_default_guard_and_the_user_id(): void
    {
        $user = $this->createUser('Ada');

        $this->actingAs($user);

        $this->assertSame(['guard' => 'web', 'id' => $user->id], AuthContext::capture());
    }

    public function test_capture_follows_the_guard_the_request_is_using(): void
    {
        $user = $this->createUser('Ada');

        $this->actingAs($user, 'admin');

        $this->assertSame(['guard' => 'admin', 'id' => $user->id], AuthContext::capture());
    }

    public function test_capture_finds_the_user_of_another_configured_guard_when_the_default_one_has_none(): void
    {
        $user = $this->createUser('Ada');

        Auth::guard('admin')->setUser($user);

        $this->assertSame('web', Auth::getDefaultDriver());
        $this->assertSame(['guard' => 'admin', 'id' => $user->id], AuthContext::capture());
    }

    public function test_capture_prefers_the_guard_the_request_uses(): void
    {
        $ada = $this->createUser('Ada');
        $grace = $this->createUser('Grace');

        Auth::guard('web')->setUser($ada);
        Auth::guard('admin')->setUser($grace);
        Auth::shouldUse('admin');

        $this->assertSame(['guard' => 'admin', 'id' => $grace->id], AuthContext::capture());
    }

    public function test_capture_skips_a_guard_whose_driver_does_not_exist(): void
    {
        config(['auth.guards' => ['missing' => ['driver' => 'no-such-driver', 'provider' => 'users'], ...config('auth.guards')]]);

        $user = $this->createUser('Ada');
        Auth::guard('admin')->setUser($user);

        $this->assertSame(['guard' => 'admin', 'id' => $user->id], AuthContext::capture());
    }

    public function test_acting_as_without_a_context_just_runs_the_callback_as_a_guest(): void
    {
        $result = AuthContext::actingAs(null, fn () => [auth()->check(), 'done']);

        $this->assertSame([false, 'done'], $result);
    }

    public function test_acting_as_logs_the_user_in_only_while_the_callback_runs(): void
    {
        $user = $this->createUser('Ada');

        $seen = AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => auth()->user()?->name);

        $this->assertSame('Ada', $seen);
        $this->assertFalse(Auth::guard('web')->hasUser());
    }

    public function test_acting_as_switches_to_the_captured_guard_and_back(): void
    {
        $user = $this->createUser('Ada');

        $seen = AuthContext::actingAs(['guard' => 'admin', 'id' => $user->id], fn () => [Auth::getDefaultDriver(), auth()->user()?->name]);

        $this->assertSame(['admin', 'Ada'], $seen);
        $this->assertSame('web', Auth::getDefaultDriver());
        $this->assertFalse(Auth::guard('admin')->hasUser());
    }

    public function test_acting_as_puts_back_a_user_who_was_already_logged_in(): void
    {
        $previous = $this->createUser('Grace');
        $user = $this->createUser('Ada');

        $this->actingAs($previous);

        AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => null);

        $this->assertSame($previous->id, Auth::guard('web')->id());
    }

    public function test_acting_as_restores_the_guard_even_when_the_callback_throws(): void
    {
        $user = $this->createUser('Ada');

        try {
            AuthContext::actingAs(['guard' => 'web', 'id' => $user->id], fn () => throw new RuntimeException('boom'));
            $this->fail('The exception should have been rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('boom', $exception->getMessage());
        }

        $this->assertFalse(Auth::guard('web')->hasUser());
    }

    public function test_acting_as_fails_when_the_user_no_longer_exists(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The user who started this job no longer exists.');

        AuthContext::actingAs(['guard' => 'web', 'id' => 999], fn () => null);
    }

    public function test_acting_as_fails_when_the_guard_has_no_user_provider(): void
    {
        config(['auth.guards.orphan' => ['driver' => 'session', 'provider' => 'missing']]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The [orphan] guard has no user provider to find who started this job.');

        AuthContext::actingAs(['guard' => 'orphan', 'id' => 1], fn () => null);
    }

    public function test_acting_as_logs_the_user_out_of_a_guard_without_forget_user(): void
    {
        $user = $this->createUser('Ada');

        Auth::extend('bare', fn () => new class implements Guard
        {
            public ?Authenticatable $current = null;

            public function check()
            {
                return $this->current !== null;
            }

            public function guest()
            {
                return $this->current === null;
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
                return $this->current !== null;
            }

            public function setUser(Authenticatable $user)
            {
                $this->current = $user;

                return $this;
            }
        });
        config(['auth.guards.bare' => ['driver' => 'bare', 'provider' => 'users']]);

        $seen = AuthContext::actingAs(['guard' => 'bare', 'id' => $user->id], fn () => auth()->user()?->name);

        $this->assertSame('Ada', $seen);
        $this->assertFalse(Auth::guard('bare')->hasUser());
    }
}
