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
        \Spatie\Permission\Models\Role::class => \App\Policies\RolePolicy::class,
        \App\Models\ImrPrinting::class => \App\Policies\IMRPrintingPolicy::class,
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

            $useStaticCache = ! app()->runningUnitTests();
            static $bypassCache = [];
            $cacheKey = method_exists($user, 'getAuthIdentifier') ? (string) $user->getAuthIdentifier() : spl_object_hash($user);
            if ($useStaticCache && array_key_exists($cacheKey, $bypassCache)) {
                return $bypassCache[$cacheKey];
            }

            $result = null;
            try {
                if (method_exists($user, 'hasRole')) {
                    if ($user->hasRole('super_admin')) {
                        $result = true;
                    } elseif (\Spatie\Permission\Models\Permission::count() === 0) {
                        // Bootstrap fallback ONLY when RBAC permissions have not been seeded yet
                        $result = true;
                    }
                }
            } catch (\Throwable $e) {
                $result = null;
            }

            if ($useStaticCache) {
                $bypassCache[$cacheKey] = $result;
            }

            return $result;
        });
    }
}
