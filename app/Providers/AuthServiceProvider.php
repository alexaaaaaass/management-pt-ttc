<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        \Illuminate\Support\Facades\Gate::before(function ($user, string $ability) {
            if (! $user) {
                return null;
            }

            static $bypassCache = [];
            $cacheKey = method_exists($user, 'getAuthIdentifier') ? (string) $user->getAuthIdentifier() : spl_object_hash($user);
            if (array_key_exists($cacheKey, $bypassCache)) {
                return $bypassCache[$cacheKey];
            }

            try {
                if (method_exists($user, 'hasRole')) {
                    if ($user->hasRole('super_admin')) {
                        return $bypassCache[$cacheKey] = true;
                    }
                    if ($user->roles()->count() === 0 || \Spatie\Permission\Models\Permission::count() === 0) {
                        return $bypassCache[$cacheKey] = true;
                    }
                }
            } catch (\Throwable $e) {
                return $bypassCache[$cacheKey] = true;
            }

            return $bypassCache[$cacheKey] = null;
        });
    }
}
