<?php

namespace App\Filament\Concerns;

/** Client-portal admin screens: Super Admins only, and only where the portal is enabled (Stage2). */
trait PortalAdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) config('portal.enabled') && (bool) auth()->user()?->isSuperAdmin();
    }
}
