<?php

namespace App\Portal;

use App\Models\Portal\AuditLog;
use App\Models\Setting;

/**
 * V5.2: independent WAFA Admin switches for the client modules that are visible before they are operational
 * (WAFA Admin → Client portal → Feature switches). All are OFF unless WAFA switches them on:
 *
 *  - requests: online service requests (V5.1 switch, same stored key).
 *  - support:  Support Center tickets.
 *  - policies: client-visible policy & benefits content published by WAFA.
 *
 * While a switch is off the client still sees the module's preview page, but every operational URL, API and POST is
 * refused on the server. Clients can never change a switch. Each change is audited.
 */
class Features
{
    public const GROUP = 'portal_features';

    /** feature => [stored key, admin label, admin description] */
    public const ALL = [
        'requests' => ['requests_enabled', 'Enable Service Requests',
            'Membership changes, urgent requests and life insurance claims submitted online by clients.'],
        'support' => ['support_enabled', 'Enable Support Center Tickets',
            'Clients open support tickets, attach documents and exchange messages with WAFA.'],
        'policies' => ['policies_enabled', 'Enable Client Policy & Benefits Content',
            'Clients see the policies, benefits and documents that WAFA has published for them.'],
    ];

    public static function on(string $feature): bool
    {
        $key = self::ALL[$feature][0] ?? throw new \InvalidArgumentException('Unknown portal feature');

        return (bool) (Setting::group(self::GROUP)[$key] ?? false);
    }

    /** @return array<string, bool> */
    public static function states(): array
    {
        return array_map(fn ($f) => self::on($f), array_combine(array_keys(self::ALL), array_keys(self::ALL)));
    }

    /** Switch a feature (WAFA Admin only). Returns true when the value changed; the change is audited. */
    public static function set(string $feature, bool $on, ?int $adminId = null): bool
    {
        if (self::on($feature) === $on) {
            return false;
        }
        Setting::put(self::GROUP, array_merge(Setting::group(self::GROUP), [self::ALL[$feature][0] => $on]));
        AuditLog::record($feature.($on ? '.enabled' : '.disabled'), null, ['admin' => $adminId]);

        return true;
    }
}
