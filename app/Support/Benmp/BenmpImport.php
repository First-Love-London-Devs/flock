<?php

namespace App\Support\Benmp;

use App\Models\BenmpRegistration;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Brings registrations from an earlier BENMP form (e.g. a Google Form sheet)
 * into benmp_registrations, run by `benmp:import`.
 *
 * Each input row: ref (unique and stable per response, e.g. the sheet's
 * timestamp), submitted_at (local time, in the tenant's timezone),
 * full_name, campus, telephone, whatsapp, amount, mode, plus anything else
 * (country) which is only echoed back in the report.
 *
 * Rules:
 *  - campus must be one of the form's gathering services (case-insensitive)
 *    or named in $aliases; otherwise the row is left out and reported;
 *  - phones and amounts are kept as typed; the amount's number goes in
 *    monthly_amount, and the typed text in amount_as_typed when it is more
 *    than that number ("30FR");
 *  - partner_status stays empty (the earlier form never asked);
 *  - a row identical to an earlier row in the same file (name, phones,
 *    amount, campus, mode) is imported once, on every run;
 *  - a ref already in the table is skipped, so a re-run adds nothing;
 *  - a row whose phone (last 9 digits) and first name match a registration
 *    already there is skipped as already registered;
 *  - written with the query builder in one transaction: no model events,
 *    no notifications, nothing sent to anyone.
 */
class BenmpImport
{
    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<string, string>  $aliases  campus as written => gathering service
     */
    public static function run(array $rows, array $aliases, string $timezone, bool $dryRun): array
    {
        $services = Benmp::gatheringServices();
        $byLower = [];
        foreach ($services as $name) {
            $byLower[mb_strtolower($name)] = $name;
        }
        $aliasLower = [];
        foreach ($aliases as $from => $to) {
            $aliasLower[mb_strtolower(trim($from))] = trim($to);
        }

        $existing = BenmpRegistration::query()->get(['id', 'full_name', 'telephone_number', 'whatsapp_number', 'import_ref']);
        $refs = $existing->pluck('import_ref')->filter()->flip();

        $report = [
            'to_import' => [], 'already_imported' => [], 'duplicate_in_file' => [],
            'already_registered' => [], 'unmatched_campus' => [], 'invalid' => [],
        ];
        $seen = [];
        $insert = [];

        foreach ($rows as $row) {
            $ref = trim((string) ($row['ref'] ?? ''));
            $name = trim(preg_replace('/\s+/u', ' ', (string) ($row['full_name'] ?? '')));
            $campus = trim((string) ($row['campus'] ?? ''));
            $tel = trim((string) ($row['telephone'] ?? ''));
            $wa = trim((string) ($row['whatsapp'] ?? ''));
            $typed = trim((string) ($row['amount'] ?? ''));
            $mode = ucfirst(mb_strtolower(trim((string) ($row['mode'] ?? ''))));
            $line = ['ref' => $ref, 'name' => $name, 'campus' => $campus, 'country' => $row['country'] ?? null];

            $problems = [];
            if ($ref === '') {
                $problems[] = 'no ref';
            }
            if ($name === '') {
                $problems[] = 'no name';
            }
            if ($tel === '' || $wa === '') {
                $problems[] = 'missing phone';
            }
            if (! in_array($mode, BenmpRegistration::PAYMENT_MODES, true)) {
                $problems[] = "mode of payment '{$mode}'";
            }
            $amount = self::number($typed);
            if ($amount === null) {
                $problems[] = "no number in amount '{$typed}'";
            }
            try {
                $submitted = Carbon::parse((string) ($row['submitted_at'] ?? ''), $timezone)->utc();
            } catch (\Throwable) {
                $submitted = null;
                $problems[] = 'bad date';
            }
            if ($problems) {
                $report['invalid'][] = $line + ['why' => implode('; ', $problems)];

                continue;
            }

            $service = $aliasLower[mb_strtolower($campus)] ?? $byLower[mb_strtolower($campus)] ?? null;
            if ($service === null || ! in_array($service, $services, true)) {
                $report['unmatched_campus'][] = $line;

                continue;
            }

            $key = implode('|', [mb_strtolower($name), self::digits($tel), self::digits($wa), $amount, $service, $mode]);
            if (isset($seen[$key])) {
                $report['duplicate_in_file'][] = $line + ['same_as' => $seen[$key]];

                continue;
            }
            $seen[$key] = $ref;

            // After the duplicate check, so a re-run still drops the second
            // copy of a response whose first copy was imported last time.
            if (isset($refs[$ref])) {
                $report['already_imported'][] = $line;

                continue;
            }

            $match = $existing->first(fn ($r) => $r->import_ref === null
                && self::firstName($r->full_name) === self::firstName($name)
                && array_intersect(self::tails([$tel, $wa]), self::tails([$r->telephone_number, $r->whatsapp_number])) !== []);
            if ($match) {
                $report['already_registered'][] = $line + ['existing_id' => $match->id, 'existing_name' => $match->full_name];

                continue;
            }

            $plain = self::plain($amount);
            $report['to_import'][] = $line + ['service' => $service, 'amount' => $typed, 'submitted_utc' => $submitted->toDateTimeString()];
            $insert[] = [
                'gathering_service' => $service,
                'full_name' => $name,
                'partner_status' => null,
                'telephone_number' => mb_substr($tel, 0, 40),
                'whatsapp_number' => mb_substr($wa, 0, 40),
                'monthly_amount' => $amount,
                'amount_as_typed' => $typed === $plain ? null : mb_substr($typed, 0, 60),
                'mode_of_payment' => $mode,
                'import_ref' => mb_substr($ref, 0, 100),
                'created_at' => $submitted,
                'updated_at' => $submitted,
            ];
        }

        $report['inserted'] = 0;
        if (! $dryRun && $insert) {
            DB::transaction(function () use ($insert) {
                foreach (array_chunk($insert, 100) as $chunk) {
                    DB::table('benmp_registrations')->insert($chunk);
                }
            });
            $report['inserted'] = count($insert);
        }

        return $report;
    }

    /** The first number in what was typed: "30FR" → 30, "5.-" → 5, "12,5" → 12.5. */
    public static function number(string $typed): ?string
    {
        if (! preg_match('/\d+(?:[.,]\d+)?/', $typed, $m)) {
            return null;
        }

        return str_replace(',', '.', $m[0]);
    }

    private static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }

    private static function digits(string $phone): string
    {
        return preg_replace('/\D/', '', $phone);
    }

    /** @return string[] last 9 digits of each number long enough to compare */
    private static function tails(array $phones): array
    {
        $out = [];
        foreach ($phones as $p) {
            $d = self::digits((string) $p);
            if (strlen($d) >= 9) {
                $out[] = substr($d, -9);
            }
        }

        return array_values(array_unique($out));
    }

    private static function firstName(?string $name): string
    {
        return mb_strtolower(strtok(trim((string) $name), ' ') ?: '');
    }
}
