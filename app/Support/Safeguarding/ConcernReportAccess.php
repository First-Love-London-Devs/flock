<?php

namespace App\Support\Safeguarding;

use App\Models\Leader;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Who may send a safeguarding concern report in this church, and who reads them.
 *
 * Each Flock church names its own Safeguarding Lead(s) with
 * `php artisan safeguarding:lead <domain> --add=<username>`. Until one is
 * named the feature is off in that church: the app shows nothing and the web
 * link is a 404, so a report can never be sent to nobody.
 *
 * The lead is a setting, not a role, on purpose: a role can be handed out from
 * the admin Roles page, and reading these reports must not be something an
 * admin can give themselves.
 */
class ConcernReportAccess
{
    public const LEADS_KEY = 'safeguarding_lead_ids';

    /** The number the forms tell people to call. Set per church (safeguarding:lead --emergency). */
    public const EMERGENCY_KEY = 'safeguarding_emergency_number';

    public const DEFAULT_EMERGENCY = '112';

    /** @return list<int> */
    public static function leadIds(): array
    {
        $ids = Setting::get(self::LEADS_KEY, []);

        return array_values(array_unique(array_map('intval', is_array($ids) ? $ids : [])));
    }

    /** The active leaders who receive reports in this church. */
    public static function reviewers(): Collection
    {
        $ids = self::leadIds();

        return $ids === [] ? collect() : Leader::query()->whereIn('id', $ids)->where('is_active', true)->get();
    }

    /** On only while someone is there to receive the reports. */
    public static function enabled(): bool
    {
        return self::reviewers()->isNotEmpty();
    }

    public static function canSubmit(mixed $leader): bool
    {
        return $leader instanceof Leader && $leader->is_active && self::enabled();
    }

    public static function canReview(mixed $leader): bool
    {
        return $leader instanceof Leader && $leader->is_active && in_array($leader->id, self::leadIds(), true);
    }

    public static function emergencyNumber(): string
    {
        $n = trim((string) Setting::get(self::EMERGENCY_KEY, ''));

        return $n === '' ? self::DEFAULT_EMERGENCY : $n;
    }

    public static function churchName(): string
    {
        $name = trim((string) Setting::get('church_name', tenant('church_name') ?? ''));

        return $name === '' ? 'Church' : $name;
    }
}
