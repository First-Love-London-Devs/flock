<?php

namespace App\Support\Benmp;

use App\Models\BenmpRegistration;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * The BENMP registrations as a spreadsheet: one row per registration, in the
 * page's order (gathering service, newest first), following the same search
 * and partner filter. Same cell safety as Poimen: a value starting with
 * = + - @ (or a tab or return) gets an apostrophe so it can never run as a
 * formula, and phone-looking values are written as ="..." so Excel keeps
 * the leading 0 or + instead of turning them into 3.2E+10.
 */
class BenmpCsv
{
    public static function download(?string $search, string $partner = 'all'): Response
    {
        [$headers, $rows] = self::table(BenmpResponses::build($search, $partner));
        $suffix = $partner === 'existing' ? '-already-partners' : ($partner === 'new' ? '-new-partners' : '');
        $suffix .= BenmpSearch::prepare($search) === null ? '' : '-search';
        $timezone = tenant()?->getTimezone() ?? config('church.timezone', 'Europe/London');
        $filename = 'benmp-registrations'.$suffix.'-'.now($timezone)->format('Y-m-d-Hi').'.csv';

        return response(self::csv($headers, $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{0: string[], 1: array<int, string[]>} */
    public static function table(array $data): array
    {
        $asks = $data['asks_gathering_service'];
        $headers = array_values(array_filter([
            $asks ? 'Gathering service' : null,
            $asks ? "Gathering service not on the form's list" : null,
            'Full name',
            'Partner status',
            'Telephone number',
            'WhatsApp number',
            'Monthly amount',
            'Mode of payment',
            'Submitted ('.$data['timezone'].')',
        ]));

        $rows = [];
        foreach ($data['groups'] as $group) {
            foreach ($group['responses'] as $r) {
                $a = collect($r['answers'])->pluck('value', 'label');
                $rows[] = array_merge($asks ? [$group['no_service'] ? '' : $group['name'], $group['on_form'] || $group['no_service'] ? '' : 'Yes'] : [], [
                    $r['name'],
                    BenmpRegistration::PARTNER_LABELS[$r['partner_status']] ?? '',
                    $a['Telephone number'] ?? '',
                    $a['WhatsApp number'] ?? '',
                    $a['Monthly amount you would like to donate'] ?? '',
                    $a['Mode of payment'] ?? '',
                    $r['submitted_at'] ? Carbon::parse($r['submitted_at'])->timezone($data['timezone'])->format('Y-m-d H:i') : '',
                ]);
            }
        }

        return [$headers, $rows];
    }

    public static function csv(array $headers, array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, array_map([self::class, 'cell'], $headers), ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, array_map([self::class, 'cell'], $row), ',', '"', '');
        }
        rewind($out);
        $csv = stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    public static function cell($value): string
    {
        $value = (string) $value;

        if (self::looksLikePhone($value)) {
            return '="'.$value.'"';
        }

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", "\n"], true)) {
            return "'".$value;
        }

        return $value;
    }

    private static function looksLikePhone(string $value): bool
    {
        $v = trim($value);
        if ($v !== $value || ! preg_match('/^\+?[0-9][0-9 ().\-]*$/', $v)) {
            return false;
        }
        $digits = strlen(preg_replace('/\D/', '', $v));

        return $digits >= 6 && ($v[0] === '0' || $v[0] === '+' || $digits >= 12);
    }
}
