<?php

namespace App\Support\Benmp;

use App\Models\BenmpRegistration;

/**
 * Every BENMP registration, grouped by gathering service, for the web page,
 * the app and the CSV (the Poimen BENMP Admin view, for one tenant).
 *
 * Every gathering service on the form is listed even with nobody in it, so
 * the page doubles as a list of who has not registered yet. An answer that
 * is no longer on the list (a service renamed after people registered) keeps
 * its own group, flagged, rather than being dropped or folded into a near
 * match. When the form does not ask, everyone is in one group.
 *
 * The partner filter (all / existing / new) and the search narrow the
 * groups; partner_counts always count every registration that matches the
 * search, so the filter chips can show their numbers. While searching or
 * filtering, empty groups are left out.
 */
class BenmpResponses
{
    public const PARTNER_FILTERS = ['all', 'existing', 'new'];

    public static function build(?string $search = null, string $partner = 'all'): array
    {
        $search = BenmpSearch::prepare($search);
        $partner = in_array($partner, self::PARTNER_FILTERS, true) ? $partner : 'all';
        $services = Benmp::gatheringServices();
        $asks = $services !== [];
        $timezone = tenant()?->getTimezone() ?? config('church.timezone', 'Europe/London');

        $groups = [];
        if ($asks) {
            foreach ($services as $name) {
                $groups[mb_strtolower($name)] = self::group($name, true);
            }
        } else {
            $groups['_all'] = self::group(Benmp::region() ?? 'All registrations', true);
        }
        $order = array_map('mb_strtolower', $services);

        // 'all' counts every matching row, including imported ones with no
        // partner answer, so the All chip always equals the full list.
        $counts = ['all' => 0, 'existing' => 0, 'new' => 0];
        $total = 0;

        $rows = BenmpRegistration::query()->orderByDesc('created_at')->orderByDesc('id')->get();
        foreach ($rows as $row) {
            $partnerLabel = BenmpRegistration::PARTNER_LABELS[$row->partner_status] ?? '';
            if ($search !== null && ! BenmpSearch::matches($search, [
                $row->full_name, $row->gathering_service, $row->telephone_number, $row->whatsapp_number,
                $row->amount_label, $row->mode_of_payment, $partnerLabel,
            ], [$row->telephone_number, $row->whatsapp_number])) {
                continue;
            }

            $counts['all']++;
            if (in_array($row->partner_status, ['existing', 'new'], true)) {
                $counts[$row->partner_status]++;
            }
            if ($partner !== 'all' && $row->partner_status !== $partner) {
                continue;
            }

            if ($asks) {
                $value = trim((string) $row->gathering_service);
                $key = $value === '' ? '_none' : mb_strtolower($value);
                $groups[$key] ??= $value === ''
                    ? self::group('No gathering service given', false, true)
                    : self::group($value, false);
            } else {
                $key = '_all';
            }

            $groups[$key]['responses'][] = [
                'id' => $row->id,
                'name' => trim($row->full_name) ?: 'No name given',
                'partner_status' => $row->partner_status,
                'gathering_service' => $row->gathering_service,
                'submitted_at' => $row->created_at?->toIso8601String(),
                'submitted_label' => $row->created_at?->copy()->timezone($timezone)->format('j M Y, H:i'),
                'answers' => self::answers($row, $asks),
            ];
            $groups[$key]['count']++;
            $total++;
        }

        // The form's own order, then answers no longer on the list (A to Z),
        // then anyone with no gathering service.
        $groups = collect($groups)
            ->sortBy(fn ($g, $k) => [
                $k === '_none' ? 2 : ($g['on_form'] ? 0 : 1),
                $g['on_form'] ? (int) array_search(mb_strtolower($g['name']), $order, true) : mb_strtolower($g['name']),
            ])
            ->values()->all();

        if ($search !== null || $partner !== 'all') {
            $groups = array_values(array_filter($groups, fn ($g) => $g['count'] > 0));
        }

        return [
            'region' => Benmp::region(),
            'asks_gathering_service' => $asks,
            'total' => $total,
            'partner_counts' => $counts,
            'partner' => $partner,
            'search' => $search['raw'] ?? '',
            'timezone' => $timezone,
            'groups' => $groups,
        ];
    }

    /** The questions in form order, as label/value pairs (name excluded). */
    public static function answers(BenmpRegistration $row, bool $withService): array
    {
        $answers = [
            ['label' => 'Are you already a partner or a new partner?', 'value' => BenmpRegistration::PARTNER_LABELS[$row->partner_status] ?? ''],
        ];
        if ($withService) {
            $answers[] = ['label' => 'Gathering service', 'value' => (string) $row->gathering_service];
        }

        return array_merge($answers, [
            ['label' => 'Telephone number', 'value' => (string) $row->telephone_number],
            ['label' => 'WhatsApp number', 'value' => (string) $row->whatsapp_number],
            ['label' => 'Monthly amount you would like to donate', 'value' => $row->amount_label],
            ['label' => 'Mode of payment', 'value' => (string) $row->mode_of_payment],
        ]);
    }

    private static function group(string $name, bool $onForm, bool $noService = false): array
    {
        return ['name' => $name, 'on_form' => $onForm, 'no_service' => $noService, 'count' => 0, 'responses' => []];
    }
}
