<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\Benmp\BenmpImport as Importer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Import registrations from an earlier BENMP form into the tenant that owns
 * a domain. Dry run unless --commit is passed. See App\Support\Benmp\BenmpImport
 * for the rules; nothing is sent to anyone.
 *
 *   php artisan benmp:import fl-eurozone.church-stack.com /tmp/rows.json \
 *       --map="Zurich & JES=Zurich"            # dry run, prints the report
 *   php artisan benmp:import ... --commit      # writes
 *
 * The JSON file is a list of rows: ref, submitted_at, full_name, campus,
 * telephone, whatsapp, amount, mode (country optional, report only).
 */
class BenmpImport extends Command
{
    protected $signature = 'benmp:import
        {domain : a domain of the tenant, e.g. fl-eurozone.church-stack.com}
        {file : JSON list of rows}
        {--map=* : campus alias, "Campus as written=Gathering service"}
        {--commit : write the rows (otherwise a dry run)}
        {--json : print the full report as JSON}';

    protected $description = 'Import BENMP registrations from an earlier form (dry run unless --commit)';

    public function handle(): int
    {
        $domain = (string) $this->argument('domain');
        $tenantId = DB::table('domains')->where('domain', $domain)->value('tenant_id');
        $tenant = $tenantId ? Tenant::find($tenantId) : null;
        if (! $tenant) {
            $this->error("No tenant is claimed for domain '{$domain}'.");

            return self::FAILURE;
        }

        $rows = json_decode((string) @file_get_contents((string) $this->argument('file')), true);
        if (! is_array($rows)) {
            $this->error('Could not read a JSON list of rows from the file.');

            return self::FAILURE;
        }

        $aliases = [];
        foreach ((array) $this->option('map') as $pair) {
            [$from, $to] = array_pad(explode('=', (string) $pair, 2), 2, '');
            if (trim($from) === '' || trim($to) === '') {
                $this->error("Bad --map '{$pair}', expected \"Campus=Gathering service\".");

                return self::FAILURE;
            }
            $aliases[trim($from)] = trim($to);
        }

        $dry = ! $this->option('commit');
        $report = null;
        $error = null;
        $tenant->run(function () use ($rows, $aliases, $tenant, $dry, &$report, &$error) {
            if (! Schema::hasColumn('benmp_registrations', 'import_ref')) {
                $error = 'benmp_registrations has no import_ref column: run `php artisan tenants:migrate` first.';

                return;
            }
            $report = Importer::run($rows, $aliases, $tenant->getTimezone(), $dry);
        });
        if ($error) {
            $this->error($error);

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }

        $this->info(($dry ? 'DRY RUN, nothing written. ' : '')."Tenant {$tenant->getTenantKey()}, timezone {$tenant->getTimezone()}, rows read: ".count($rows));
        foreach (['to_import', 'already_imported', 'duplicate_in_file', 'already_registered', 'unmatched_campus', 'invalid'] as $k) {
            $this->line(sprintf('  %-19s %d', $k.':', count($report[$k])));
        }
        $byCountry = [];
        foreach ($report['to_import'] as $r) {
            $byCountry[$r['country'] ?? '?'][$r['service']] = ($byCountry[$r['country'] ?? '?'][$r['service']] ?? 0) + 1;
        }
        foreach ($byCountry as $country => $svc) {
            $this->line("  {$country} ".array_sum($svc).': '.collect($svc)->map(fn ($n, $s) => "{$s} {$n}")->implode(', '));
        }
        $this->line('  inserted: '.$report['inserted']);

        return self::SUCCESS;
    }
}
