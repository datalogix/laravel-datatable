<?php

namespace Datalogix\DataTable\Support;

use Closure;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use RuntimeException;

/**
 * Carries who started an export/import into its queued job. A worker has no logged-in user, so without
 * this an authorize() callback or a query() scoped to auth()->user() would run as a guest there.
 */
class AuthContext
{
    /**
     * The user of the guard the request uses (the default one, or the one its middleware picked with shouldUse()),
     * or else of the first other configured guard someone is logged in with (an "admin" guard on its own routes).
     *
     * @return array{guard: string, id: mixed}|null
     */
    public static function capture(): ?array
    {
        $default = Auth::getDefaultDriver();
        $guards = array_unique([$default, ...array_keys((array) config('auth.guards', []))]);

        foreach ($guards as $guard) {
            try {
                $id = Auth::guard($guard)->id();
            } catch (InvalidArgumentException) {
                // A guard configured with a driver the app doesn't have (yet).
                continue;
            }

            if ($id !== null) {
                return ['guard' => $guard, 'id' => $id];
            }
        }

        return null;
    }

    /**
     * Runs $callback as the captured user, then puts the guard back the way it was: a queue worker is a
     * long-lived process, so the user must not leak into whatever job it runs next.
     *
     * @param  array{guard: string, id: mixed}|null  $context  What capture() gave.
     */
    public static function actingAs(?array $context, Closure $callback): mixed
    {
        if ($context === null) {
            return $callback();
        }

        $provider = Auth::createUserProvider(config("auth.guards.{$context['guard']}.provider"))
            ?? throw new RuntimeException("The [{$context['guard']}] guard has no user provider to find who started this job.");

        $user = $provider->retrieveById($context['id']);

        if ($user === null) {
            throw new RuntimeException('The user who started this job no longer exists.');
        }

        $previousDriver = Auth::getDefaultDriver();
        $guard = Auth::guard($context['guard']);
        $previousUser = $guard->hasUser() ? $guard->user() : null;

        Auth::shouldUse($context['guard']);
        $guard->setUser($user);

        try {
            return $callback();
        } finally {
            if ($previousUser !== null) {
                $guard->setUser($previousUser);
            } elseif (method_exists($guard, 'forgetUser')) {
                $guard->forgetUser();
            } else {
                // A guard that can't log out (only the Guard contract) is dropped: the next job gets a fresh one.
                Auth::forgetGuards();
            }

            Auth::shouldUse($previousDriver);
        }
    }
}
