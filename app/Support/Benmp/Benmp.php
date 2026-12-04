<?php

namespace App\Support\Benmp;

use App\Models\Setting;

/**
 * Per-tenant switches for the BENMP Partner Registration form.
 *
 * Off on every tenant by default, so deploying the shared codebase never
 * shows the form, the admin page or the app screen anywhere it is not
 * wanted. `php artisan benmp:enable <domain>` turns it on for the tenant that
 * owns the domain and pins the public form to that host (the go-church
 * tenant answers on both gochurch. and fl-eurozone., and BENMP is a Eurozone
 * form), the same way the camp form works.
 *
 * The gathering services offered on the form are a per-tenant list (set by
 * benmp:enable --services), not invented in code. An empty list means the
 * form does not ask, like Poimen's general and London forms.
 */
class Benmp
{
    public const ENABLED_KEY = 'benmp_enabled';

    public const DOMAIN_KEY = 'benmp_domain';

    public const CLOSED_KEY = 'benmp_registrations_closed';

    public const SERVICES_KEY = 'benmp_gathering_services';

    /** The name shown on the form's tag and the admin page, e.g. "Europe". */
    public const REGION_KEY = 'benmp_region';

    /** Leader roles that see the registrations in the app. */
    public const VIEWER_ROLES = ['benmp-admin', 'super-admin'];

    public static function enabled(): bool
    {
        return (bool) Setting::get(self::ENABLED_KEY, false);
    }

    public static function closed(): bool
    {
        return (bool) Setting::get(self::CLOSED_KEY, false);
    }

    public static function domain(): ?string
    {
        $host = Setting::get(self::DOMAIN_KEY);

        return filled($host) ? (string) $host : null;
    }

    public static function region(): ?string
    {
        $region = trim((string) Setting::get(self::REGION_KEY, ''));

        return $region === '' ? null : $region;
    }

    /** Bank accounts for this form, by area (config/benmp.php). */
    public static function bankAccounts(): array
    {
        // Not a dotted config key: the host has dots in it.
        return config('benmp.bank_accounts')[self::domain() ?? ''] ?? [];
    }

    /** @return string[] */
    public static function gatheringServices(): array
    {
        $list = Setting::get(self::SERVICES_KEY, []);
        if (! is_array($list)) {
            return [];
        }

        $clean = [];
        foreach ($list as $name) {
            $name = trim((string) $name);
            if ($name !== '' && ! in_array($name, $clean, true)) {
                $clean[] = $name;
            }
        }

        return $clean;
    }

    public static function asksGatheringService(): bool
    {
        return self::gatheringServices() !== [];
    }
}
