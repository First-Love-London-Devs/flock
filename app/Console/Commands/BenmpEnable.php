<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\Tenant;
use App\Support\Benmp\Benmp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turn the BENMP Partner Registration form on (or off) for the tenant that
 * owns a domain, pin the public form to that domain, and set the gathering
 * services it offers. Mirrors camp:enable.
 *
 *   php artisan benmp:enable fl-eurozone.church-stack.com --region=Europe \
 *       --services="Go Church Antwerp|Go Church Ghent"     # go live with this list
 *   php artisan benmp:enable fl-eurozone.church-stack.com --close   # stop taking registrations
 *   php artisan benmp:enable fl-eurozone.church-stack.com --open    # take them again
 *   php artisan benmp:enable fl-eurozone.church-stack.com --off     # hide form, page and app screen
 *
 * --services replaces the whole list ("|" between names); --no-services
 * empties it, so the form stops asking. Without either, the list is kept.
 * Idempotent: prints the resulting state.
 */
class BenmpEnable extends Command
{
    protected $signature = 'benmp:enable
        {domain : the host the form should serve on, e.g. fl-eurozone.church-stack.com}
        {--region= : the name on the form tag, e.g. Europe}
        {--services= : the gathering services, separated by |}
        {--no-services : stop asking for a gathering service}
        {--off : hide BENMP on this tenant}
        {--close : stop taking registrations (form shows "closed")}
        {--open : take registrations again}';

    protected $description = 'Enable/disable the BENMP partner registration form for the tenant that owns a domain';

    public function handle(): int
    {
        $domain = (string) $this->argument('domain');

        if ($this->option('close') && $this->option('open')) {
            $this->error('Pass either --close or --open, not both.');

            return self::FAILURE;
        }
        if ($this->option('services') !== null && $this->option('no-services')) {
            $this->error('Pass either --services or --no-services, not both.');

            return self::FAILURE;
        }

        $tenantId = DB::table('domains')->where('domain', $domain)->value('tenant_id');
        $tenant = $tenantId ? Tenant::find($tenantId) : null;
        if (! $tenant) {
            $this->error("No tenant is claimed for domain '{$domain}'. Check `php artisan tenants:list`.");

            return self::FAILURE;
        }

        $state = [];
        $tenant->run(function () use ($domain, &$state) {
            if ($this->option('off')) {
                Setting::set(Benmp::ENABLED_KEY, false, 'boolean');
            } else {
                Setting::set(Benmp::ENABLED_KEY, true, 'boolean');
                Setting::set(Benmp::DOMAIN_KEY, $domain, 'string');
            }
            if ($this->option('close')) {
                Setting::set(Benmp::CLOSED_KEY, true, 'boolean');
            }
            if ($this->option('open')) {
                Setting::set(Benmp::CLOSED_KEY, false, 'boolean');
            }
            if ($this->option('region') !== null) {
                Setting::set(Benmp::REGION_KEY, trim((string) $this->option('region')), 'string');
            }
            if ($this->option('services') !== null) {
                $list = array_values(array_unique(array_filter(array_map('trim', explode('|', (string) $this->option('services'))), 'strlen')));
                Setting::set(Benmp::SERVICES_KEY, $list, 'json');
            }
            if ($this->option('no-services')) {
                Setting::set(Benmp::SERVICES_KEY, [], 'json');
            }

            $state = [
                'enabled' => Benmp::enabled(),
                'domain' => Benmp::domain(),
                'closed' => Benmp::closed(),
                'region' => Benmp::region(),
                'services' => Benmp::gatheringServices(),
                'table' => Schema::hasTable('benmp_registrations'),
                'role' => DB::table('role_definitions')->where('slug', 'benmp-admin')->exists(),
            ];
        });

        $this->info("Tenant: {$tenant->getTenantKey()}  (domain {$domain})");
        $this->line('  benmp_enabled: '.($state['enabled'] ? 'true' : 'false'));
        $this->line('  benmp_domain:  '.($state['domain'] ?: '(all domains)'));
        $this->line('  closed:        '.($state['closed'] ? 'true' : 'false'));
        $this->line('  region:        '.($state['region'] ?: '(none)'));
        $this->line('  services ('.count($state['services']).'): '.($state['services'] ? implode(' | ', $state['services']) : '(form does not ask)'));
        if (! $state['table'] || ! $state['role']) {
            $this->warn('  benmp_registrations table or BENMP Admin role missing: run `php artisan tenants:migrate` first.');
        }
        if ($state['enabled']) {
            $this->line("  form: https://{$domain}/benmp");
        }

        return self::SUCCESS;
    }
}
