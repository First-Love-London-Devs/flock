<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BenmpRegistration;
use App\Support\Benmp\Benmp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The BENMP feed Poimen pulls so the BENMP Admin there (PC) sees this
 * tenant's registrations without a Flock account. Read only, token guarded
 * (BenmpFeedToken), rate limited on the route, never cached.
 *
 * index: registrations with an id above ?after_id, oldest first, at most
 * ?limit (default and max 200), with the cursor for the next call. Only the
 * fields Poimen shows, plus the form's list of gathering services (so
 * Poimen can list every one, empty ones too); nothing else about the
 * tenant leaves Flock.
 *
 * ids: every current registration id and nothing else, so Poimen can drop
 * copies of entries deleted here.
 *
 * Payloads are never logged.
 */
class BenmpFeedController extends Controller
{
    public const MAX_LIMIT = 200;

    private const FIELDS = [
        'id', 'gathering_service', 'full_name', 'partner_status', 'telephone_number',
        'whatsapp_number', 'monthly_amount', 'amount_as_typed', 'mode_of_payment', 'created_at',
    ];

    public function index(Request $request): JsonResponse
    {
        abort_unless(Benmp::enabled(), 404);

        $data = $request->validate([
            'after_id' => 'nullable|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:'.self::MAX_LIMIT,
        ]);
        $afterId = (int) ($data['after_id'] ?? 0);
        $limit = (int) ($data['limit'] ?? self::MAX_LIMIT);

        $rows = BenmpRegistration::query()
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit + 1)
            ->get(self::FIELDS);

        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return $this->noStore(response()->json([
            'region' => Benmp::region(),
            'gathering_services' => Benmp::gatheringServices(),
            'data' => $rows->map(fn (BenmpRegistration $r) => [
                'id' => $r->id,
                'gathering_service' => $r->gathering_service,
                'full_name' => $r->full_name,
                'partner_status' => $r->partner_status,
                'telephone_number' => $r->telephone_number,
                'whatsapp_number' => $r->whatsapp_number,
                'monthly_amount' => $r->amount_label,
                'mode_of_payment' => $r->mode_of_payment,
                'submitted_at' => $r->created_at?->toIso8601String(),
            ])->values(),
            'next_after_id' => $rows->isEmpty() ? $afterId : $rows->last()->id,
            'has_more' => $hasMore,
        ]));
    }

    public function ids(): JsonResponse
    {
        abort_unless(Benmp::enabled(), 404);

        return $this->noStore(response()->json([
            'ids' => BenmpRegistration::query()->orderBy('id')->pluck('id'),
        ]));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
