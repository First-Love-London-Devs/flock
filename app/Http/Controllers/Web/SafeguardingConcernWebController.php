<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Safeguarding\ConcernReportAccess;

use App\Support\Safeguarding\ConcernReportForm;
use App\Support\Safeguarding\ConcernReportSubmission;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The safeguarding concern report as a public web link, for people without the
 * Flock app. Per church: a 404 until the church has a Safeguarding Lead.
 *
 * It ends exactly where the app form does: an encrypted PDF only the Safeguarding Lead can
 * open, and a push with no details. The page has no session, no cookies, no
 * third-party anything, and nothing a visitor can read back. Answers never
 * reach the database unencrypted, the session or a log line.
 */
class SafeguardingConcernWebController extends Controller
{
    /** A person cannot read the page and fill in a report this fast. */
    public const MIN_SECONDS = 8;

    /** A form left open in a tab this long is still accepted. */
    public const MAX_SECONDS = 7 * 24 * 3600;

    public const HONEYPOT = 'website';

    /** Real-looking reports accepted per day per church (each one pushes to the lead). */
    public const DAILY_LIMIT = 60;

    public const DAILY_KEY = 'sg-web-daily';

    public static function dailyKey(): string
    {
        return self::DAILY_KEY.'|'.(tenant()?->getTenantKey() ?? 'central');
    }

    public const BLOCKED_MESSAGE = 'Too many reports have been sent from here just now, so this one was not sent. Nothing has been saved. Please phone your Designated Safeguarding Lead instead. If anyone is in immediate danger, call the emergency services.';

    public function show(): Response
    {
        abort_unless(ConcernReportAccess::enabled(), 404);

        $nonce = Str::random(32);

        return response()
            ->view('safeguarding.concern-report', [
                'nonce' => $nonce,
                'formToken' => Crypt::encryptString((string) now()->timestamp),
                'honeypot' => self::HONEYPOT,
                'church' => ConcernReportAccess::churchName(),
                'emergency' => ConcernReportAccess::emergencyNumber(),
                'options' => [
                    'person_roles' => ConcernReportForm::PERSON_ROLES,
                    'child_or_adult' => ConcernReportForm::CHILD_OR_ADULT,
                    'connections' => ConcernReportForm::CONNECTIONS,
                    'at_risk' => ConcernReportForm::AT_RISK,
                    'concern_types' => ConcernReportForm::CONCERN_TYPES,
                    'came_to_attention' => ConcernReportForm::CAME_TO_ATTENTION,
                    'shared_how' => ConcernReportForm::SHARED_HOW,
                    'yes_no_not_sure' => ConcernReportForm::YES_NO_NOT_SURE,
                    'support_needed' => ConcernReportForm::SUPPORT_NEEDED,
                    'contacted' => ConcernReportForm::CONTACTED,
                    'told_next_steps' => ConcernReportForm::TOLD_NEXT_STEPS,
                ],
            ])
            ->withHeaders(self::privateHeaders($nonce));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(ConcernReportAccess::enabled(), 404);

        // Bots get the same thank-you a person does, so there is nothing to tune
        // against, and nothing is saved or sent.
        if ($this->looksAutomated($request)) {
            return $this->thanks();
        }

        $validator = Validator::make(
            $request->except(['form_token', self::HONEYPOT]),
            ConcernReportForm::rules(),
            ConcernReportForm::messages()
        );

        // The messages go back; the answers are never echoed, flashed or logged.
        if ($validator->fails()) {
            return $this->json([
                'success' => false,
                'message' => 'Some answers need another look before the report can be sent.',
                'errors' => $validator->errors(),
            ], 422);
        }

        // Counted only now, after the bot and form checks, so junk requests
        // cannot use up the day's allowance and block real reports.
        if (RateLimiter::tooManyAttempts(self::dailyKey(), self::DAILY_LIMIT)) {
            return self::blocked();
        }
        RateLimiter::hit(self::dailyKey(), 24 * 3600);

        if (! ConcernReportSubmission::submit($validator->validated(), ConcernReportSubmission::VIA_WEB)) {
            return $this->json([
                'success' => false,
                'message' => 'Your report could not be sent. Nothing has been saved. Please try again, and if it keeps failing, phone your Designated Safeguarding Lead.',
            ], 500);
        }

        return $this->thanks();
    }

    /** What a blocked sender sees: no answers echoed, and who to phone instead. */
    public static function blocked(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => self::BLOCKED_MESSAGE,
        ], 429)->withHeaders(self::privateHeaders());
    }

    private function looksAutomated(Request $request): bool
    {
        if (filled($request->input(self::HONEYPOT))) {
            return true;
        }

        $token = $request->input('form_token');
        if (! is_string($token) || $token === '') {
            return true;
        }

        try {
            $issued = (int) Crypt::decryptString($token);
        } catch (DecryptException) {
            return true;
        }

        $age = now()->timestamp - $issued;

        return $age < self::MIN_SECONDS || $age > self::MAX_SECONDS;
    }

    private function thanks(): JsonResponse
    {
        return $this->json([
            'success' => true,
            'message' => 'Thank you. Your report has been sent to the Designated Safeguarding Lead.',
        ], 201);
    }

    private function json(array $body, int $status): JsonResponse
    {
        return response()->json($body, $status)->withHeaders(self::privateHeaders());
    }

    private static function privateHeaders(?string $nonce = null): array
    {
        $script = $nonce ? "'nonce-{$nonce}'" : "'none'";

        return [
            'X-Robots-Tag' => 'noindex, nofollow, noarchive, nosnippet',
            'Cache-Control' => 'no-store, private, max-age=0',
            'Pragma' => 'no-cache',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "default-src 'none'; script-src {$script}; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()',
        ];
    }
}
