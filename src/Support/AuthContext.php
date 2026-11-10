<?php

namespace Datalogix\DataTable\Support;

use Closure;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Carries who started an export/import into its queued job. A worker has no logged-in user, so without
 * this an authorize() callback or a query() scoped to auth()->user() would run as a guest there.
 */
class AuthContext
{
    /**
     * @return array{guard: string, id: mixed}|null
     */
    public static function capture(): ?array
    {
        $guard = Auth::getDefaultDriver();
        $id = Auth::guard($guard)->id();

        return $id === null ? null : ['guard' => $guard, 'id' => $id];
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
