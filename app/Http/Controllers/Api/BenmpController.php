<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\BenmpRegistrationController;
use App\Support\Benmp\Benmp;
use App\Support\Benmp\BenmpResponses;
use App\Support\Benmp\BenmpSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The BENMP registrations for the app (BENMP Admin and Super Admin roles,
 * see the route's CheckRole). Read only, the same data as the web page.
 */
class BenmpController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless(Benmp::enabled(), 404);
        [$search, $partner] = $this->filters($request);

        return response()->json(['success' => true, 'data' => BenmpResponses::build($search, $partner)]);
    }

    /**
     * A short-lived link to the CSV, for the app to open in the browser.
     * Same search and partner filter as the screen.
     */
    public function exportLink(Request $request): JsonResponse
    {
        abort_unless(Benmp::enabled(), 404);
        [$search, $partner] = $this->filters($request);

        $url = $request->getSchemeAndHttpHost().'/benmp/export?'
            .BenmpRegistrationController::exportQuery($request->user()->id, $partner, $search ?? '');

        return response()->json([
            'success' => true,
            'url' => $url,
            'expires_in_minutes' => BenmpRegistrationController::EXPORT_LINK_MINUTES,
        ]);
    }

    private function filters(Request $request): array
    {
        $search = $request->query('search');
        $search = is_string($search) ? mb_substr($search, 0, BenmpSearch::MAX_LENGTH) : null;
        $partner = $request->query('partner');
        $partner = in_array($partner, BenmpResponses::PARTNER_FILTERS, true) ? $partner : 'all';

        return [$search, $partner];
    }
}
