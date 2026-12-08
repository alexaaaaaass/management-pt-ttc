<?php

namespace App\Support\Filament;

use BezhanSalleh\FilamentShield\Traits\HasPageShield;

/**
 * Wrapper HasPageShield yang tetap menghormati `$shouldRegisterNavigation = false`
 * pada halaman tab/sub-page tersembunyi sembari tetap menegakkan proteksi akses URL.
 */
trait ShieldProtectedPage
{
    use HasPageShield;

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return static::$shouldRegisterNavigation && static::canAccess();
    }
}
