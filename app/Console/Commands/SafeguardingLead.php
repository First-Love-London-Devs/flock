<?php

namespace App\Console\Commands;

use App\Models\Leader;
use App\Models\Setting;
use App\Support\Safeguarding\ConcernReportAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Name (or remove) a church's Safeguarding Lead: the only person who receives
 * and can open that church's safeguarding concern reports. With no active
 * lead the feature is off there: the app shows nothing and the web link is a
 * 404. Run inside the church, like flock:overseer:
 *
 *   php artisan tenants:run safeguarding:lead --tenants=<id> --option="add=nancy.k"
 *   php artisan tenants:run safeguarding:lead --tenants=<id> --option="remove=nancy.k"
 *   php artisan tenants:run safeguarding:lead --tenants=<id> --option="emergency=112"
 *   php artisan tenants:run safeguarding:lead --tenants=<id> --option="off=1"
 *   php artisan tenants:run safeguarding:lead --tenants=<id>          # just show who it is
 *
 * --add/--remove take a leader's app username. Idempotent.
 */
class SafeguardingLead extends Command
{
    protected $signature = 'safeguarding:lead
        {--add=* : app username of a leader to make Safeguarding Lead}
        {--remove=* : app username of a leader to stop being Safeguarding Lead}
        {--emergency= : the emergency number the forms tell people to call, e.g. 112 or 999}
        {--off : remove every lead, which switches safeguarding reports off here}';

    protected $description = 'Set who receives safeguarding concern reports in this church (run with tenants:run)';

    public function handle(): int
    {
        if (! Schema::hasTable('leaders')) {
            $this->error('Run this inside a church: php artisan tenants:run safeguarding:lead --tenants=<id> --option="add=<username>"');

            return self::FAILURE;
        }
        if (! Schema::hasTable('safeguarding_concern_reports')) {
            $this->error('The safeguarding_concern_reports table is missing here: run `php artisan tenants:migrate` first.');

            return self::FAILURE;
        }

        $ids = $this->option('off') ? [] : ConcernReportAccess::leadIds();

        foreach ((array) $this->option('add') as $username) {
            $leader = Leader::where('username', $username)->first();
            if (! $leader) {
                $this->error("No leader with the username '{$username}' in this church. Nothing changed.");

                return self::FAILURE;
            }
            if (! $leader->is_active) {
                $this->warn("'{$username}' is not active, so they will not receive reports until they are.");
            }
            $ids[] = $leader->id;
        }

        foreach ((array) $this->option('remove') as $username) {
            $id = Leader::where('username', $username)->value('id');
            $ids = array_values(array_filter($ids, fn ($x) => $x !== $id));
        }

        Setting::set(ConcernReportAccess::LEADS_KEY, array_values(array_unique(array_map('intval', $ids))), 'json');

        if ($this->option('emergency') !== null) {
            Setting::set(ConcernReportAccess::EMERGENCY_KEY, trim((string) $this->option('emergency')), 'string');
        }

        $leads = Leader::whereIn('id', ConcernReportAccess::leadIds())->get(['username', 'is_active'])
            ->map(fn ($l) => $l->username.($l->is_active ? '' : ' (not active)'))->all();
        $on = ConcernReportAccess::enabled();

        $this->info('Church: '.ConcernReportAccess::churchName());
        $this->line('  Safeguarding Lead(s): '.($leads ? implode(', ', $leads) : '(none)'));
        $this->line('  Emergency number:     '.ConcernReportAccess::emergencyNumber());
        $this->line('  Reports:              '.($on ? 'ON' : 'OFF (no active lead)'));
        if ($on) {
            foreach (tenant()?->domains?->pluck('domain') ?? [] as $domain) {
                $this->line("  Web link: https://{$domain}/safeguarding/report");
            }
        }

        return self::SUCCESS;
    }
}
