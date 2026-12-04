<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BenmpRegistration;
use App\Models\Leader;
use App\Support\Benmp\Benmp;
use App\Support\Benmp\BenmpCsv;
use App\Support\Benmp\BenmpResponses;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Public, no-login BENMP Partner Registration form, with the same questions
 * and flyer look as Poimen's BENMP forms (Bank and Cash only, no MoMo).
 *
 * Off on every tenant until `benmp:enable` turns it on, and then served only
 * on the host it was enabled for (see Benmp).
 *
 * Also serves the app's CSV export: the app asks the API for a short-lived
 * signed link (BenmpController::exportLink) and opens it in the phone's
 * browser, which downloads the file. That needs no new native code, so it
 * ships over the air.
 */
class BenmpRegistrationController extends Controller
{
    /** How long an app export link stays valid. */
    public const EXPORT_LINK_MINUTES = 10;

    private function ensureEnabled(): void
    {
        abort_unless(Benmp::enabled(), 404);

        $host = Benmp::domain();
        if ($host !== null) {
            abort_unless(request()->getHost() === $host, 404);
        }
    }

    public function show()
    {
        $this->ensureEnabled();

        return view('benmp-form', [
            'region' => Benmp::region(),
            'services' => Benmp::gatheringServices(),
            'closed' => Benmp::closed(),
            'accounts' => Benmp::bankAccounts(),
            'done' => (bool) session('benmp_done'),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureEnabled();

        if (Benmp::closed()) {
            return redirect('/benmp');
        }

        $services = Benmp::gatheringServices();
        $phone = ['required', 'string', 'max:40', 'regex:/^\+?[0-9 ().\-\/]{6,}$/'];

        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'partner_status' => ['required', Rule::in(array_keys(BenmpRegistration::PARTNER_LABELS))],
            'gathering_service' => $services === [] ? ['prohibited'] : ['required', 'string', Rule::in($services)],
            'telephone_number' => $phone,
            'whatsapp_number' => $phone,
            'monthly_amount' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'mode_of_payment' => ['required', Rule::in(BenmpRegistration::PAYMENT_MODES)],
        ], [
            'regex' => 'Please enter a phone number, using only digits, spaces and a leading +.',
            'gathering_service.required' => 'Please choose your gathering service.',
            'partner_status.required' => 'Please say whether you are already a partner or a new partner.',
            'mode_of_payment.required' => 'Please choose how you will pay.',
        ]);

        $data['full_name'] = trim(preg_replace('/\s+/u', ' ', $data['full_name']));
        BenmpRegistration::create($data);

        // Explicit path, not route(): tenant routes register late so names don't resolve.
        return redirect('/benmp')->with('benmp_done', true);
    }

    /**
     * The CSV for the app, from a link signed by the API a few minutes ago.
     * The leader is checked again here, so a link stops working as soon as
     * their BENMP Admin role is taken away.
     */
    public function export(Request $request)
    {
        abort_unless(Benmp::enabled(), 404);

        $leaderId = (int) $request->query('leader');
        $expires = (int) $request->query('expires');
        $partner = (string) $request->query('partner', 'all');
        $search = (string) $request->query('search', '');
        $signature = (string) $request->query('signature', '');

        abort_unless(hash_equals(self::sign($leaderId, $expires, $partner, $search), $signature), 403);
        abort_if($expires < now()->timestamp, 403, 'This download link has expired. Tap Export again in the app.');

        $leader = Leader::query()->where('is_active', true)->find($leaderId);
        abort_unless($leader && $leader->hasAnyRole(Benmp::VIEWER_ROLES), 403);

        $partner = in_array($partner, BenmpResponses::PARTNER_FILTERS, true) ? $partner : 'all';

        return BenmpCsv::download($search, $partner);
    }

    /** The signed query string for an app export link. */
    public static function exportQuery(int $leaderId, string $partner, string $search): string
    {
        $expires = now()->addMinutes(self::EXPORT_LINK_MINUTES)->timestamp;

        return http_build_query([
            'leader' => $leaderId,
            'expires' => $expires,
            'partner' => $partner,
            'search' => $search,
            'signature' => self::sign($leaderId, $expires, $partner, $search),
        ]);
    }

    private static function sign(int $leaderId, int $expires, string $partner, string $search): string
    {
        $tenant = (string) (tenant()?->getTenantKey() ?? '');

        return hash_hmac('sha256', implode("\n", ['benmp-export', $tenant, $leaderId, $expires, $partner, $search]), (string) config('app.key'));
    }
}
