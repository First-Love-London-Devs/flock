<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BenmpController;
use App\Http\Controllers\Api\BenmpFeedController;
use App\Http\Controllers\Api\BirthdayController;
use App\Http\Controllers\Api\BishopController;
use App\Http\Controllers\Api\BrandingController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\GovernorController;
use App\Http\Controllers\Api\GroupController;
use App\Http\Controllers\Api\GroupTypeController;
use App\Http\Controllers\Api\LeaderController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\MemberPhotoController;
use App\Http\Controllers\Api\NonMemberController;
use App\Http\Controllers\Api\PushNotificationController;
use App\Http\Controllers\Api\SafeguardingConcernController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\UnderstandingCampaignController;
use App\Http\Controllers\Web\AdminPasswordController;
use App\Http\Controllers\Web\AttendanceCounterController;
use App\Http\Controllers\Web\BenmpRegistrationController;
use App\Http\Controllers\Web\CampRegistrationController;
use App\Http\Controllers\Web\LeaderPasswordController;
use App\Http\Controllers\Web\SafeguardingConcernWebController;
use App\Http\Controllers\Web\WelcomeFormController;
use App\Http\Middleware\BenmpFeedToken;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\InitializeLeaderScope;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {
    Route::get('/', function () {
        return response()->json([
            'app' => 'Flock',
            'tenant' => tenant('church_name'),
            'status' => 'ok',
        ]);
    });

    // Public first-timer / convert capture form (Understanding Campaign), per Stream.
    Route::get('/welcome', [WelcomeFormController::class, 'index'])->name('welcome.index');
    Route::get('/welcome/{stream}', [WelcomeFormController::class, 'show'])->name('welcome-form.show');
    /* Public, so unlimited by default. 10 a minute is far more than a real
       visitor filling this in once, and useless to anyone scripting it. */
    Route::post('/welcome/{stream}', [WelcomeFormController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('welcome-form.store');

    // Public ushers attendance counter (kiosk tap-counter), per Stream.
    Route::get('/attendance-counter', [AttendanceCounterController::class, 'index'])->name('attendance-counter.index');
    Route::get('/attendance-counter/{stream}', [AttendanceCounterController::class, 'show'])->name('attendance-counter.show');
    /* A kiosk tap-counter: ushers really do tap fast, so this is loose
       enough not to interrupt a door count and tight enough that nobody can
       drive the attendance figure to an arbitrary number from a laptop. */
    Route::post('/attendance-counter/{stream}/increment', [AttendanceCounterController::class, 'increment'])
        ->middleware('throttle:120,1')
        ->name('attendance-counter.increment');
    /* Undo is rate-limited harder than the tap. A stray tap is one mistake;
       being able to hammer undo from outside is a way to walk a count down to
       nothing, and nobody legitimately undoes sixty times a minute. */
    Route::post('/attendance-counter/{stream}/undo', [AttendanceCounterController::class, 'undo'])
        ->middleware('throttle:30,1')
        ->name('attendance-counter.undo');
    Route::post('/attendance-counter/{stream}/counts', [AttendanceCounterController::class, 'counts'])
        ->middleware('throttle:60,1')
        ->name('attendance-counter.counts');

    // Public camp registration (the current Eurozone camp, see CampRegistrationController), no login.
    // A real registrant fills this once; the throttle is generous for that and
    // useless to anyone scripting it.
    Route::get('/camp', [CampRegistrationController::class, 'landing'])->name('camp.landing');
    Route::get('/camp/register', [CampRegistrationController::class, 'register'])->name('camp.register');
    // Link-only organisers' view of the registrations (+ CSV). The {key} is a
    // per-tenant share key (camp:enable --share); anything else is a 404.
    Route::get('/camp/responses/{key}', [CampRegistrationController::class, 'responses'])
        ->middleware('throttle:60,1')
        ->name('camp.responses');
    Route::get('/camp/responses/{key}/csv', [CampRegistrationController::class, 'responsesCsv'])
        ->middleware('throttle:20,1')
        ->name('camp.responses.csv');
    Route::post('/camp/responses/{key}/delete/{registration}', [CampRegistrationController::class, 'destroyResponse'])
        ->whereNumber('registration')
        ->middleware('throttle:60,1')
        ->name('camp.responses.delete');
    Route::post('/camp/register', [CampRegistrationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('camp.store');

    // A leader sets their own app password from an emailed link (Oversight).
    Route::get('/leader/password/{leader}', [LeaderPasswordController::class, 'edit'])
        ->whereNumber('leader')
        ->middleware(['signed', 'throttle:20,1'])
        ->name('leader.password.edit');
    Route::post('/leader/password/{leader}', [LeaderPasswordController::class, 'update'])
        ->whereNumber('leader')
        ->middleware(['signed', 'throttle:10,1'])
        ->name('leader.password.update');

    // A web admin sets their own panel password from an emailed link
    // (flock:admin-login-link). Kept off /admin so Filament never sees it.
    Route::get('/admin-password/{user}', [AdminPasswordController::class, 'edit'])
        ->whereNumber('user')
        ->middleware(['signed', 'throttle:20,1'])
        ->name('admin.password.edit');
    Route::post('/admin-password/{user}', [AdminPasswordController::class, 'update'])
        ->whereNumber('user')
        ->middleware(['signed', 'throttle:10,1'])
        ->name('admin.password.update');

    // Public BENMP Partner Registration (off until benmp:enable), no login.
    Route::get('/benmp', [BenmpRegistrationController::class, 'show'])->name('benmp.form');
    Route::post('/benmp', [BenmpRegistrationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('benmp.store');
    // The app's CSV download: a short-lived link signed by /api/v1/benmp/export-link.
    Route::get('/benmp/export', [BenmpRegistrationController::class, 'export'])
        ->middleware('throttle:20,1')
        ->name('benmp.export');
});

// Safeguarding concern report as a public web link (no app, no sign-in), per
// church, 404 until the church has a Safeguarding Lead. No session, cookies or
// CSRF: nothing a visitor types is ever held outside the encrypted PDF. The
// form carries its own signed, timed token and a honeypot instead.
Route::middleware([
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
    \Illuminate\Routing\Middleware\SubstituteBindings::class,
])->group(function () {
    Route::get('/safeguarding/report', [SafeguardingConcernWebController::class, 'show'])
        ->middleware('throttle:60,1')->name('safeguarding.web.show');
    Route::post('/safeguarding/report', [SafeguardingConcernWebController::class, 'store'])
        ->middleware('throttle:safeguarding-web')->name('safeguarding.web.store');
});

Route::middleware([
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->prefix('api/v1')->group(function () {
    // Public routes (no auth required)
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::get('/branding', [BrandingController::class, 'index']);

    // BENMP feed for Poimen: server to server, read only, its own token (no
    // user login), 30 calls a minute, counted before the token check so
    // guessing is throttled too. See BenmpFeedController.
    Route::prefix('benmp/feed')->middleware(['throttle:30,1', BenmpFeedToken::class])->group(function () {
        Route::get('/', [BenmpFeedController::class, 'index']);
        Route::get('ids', [BenmpFeedController::class, 'ids']);
    });

    // Protected routes
    Route::middleware(['auth:sanctum', InitializeLeaderScope::class])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);

        // Group Types — reads for any authenticated leader; writes admin-only.
        Route::apiResource('group-types', GroupTypeController::class)->only(['index', 'show']);
        Route::middleware([CheckRole::class.':admin,super-admin'])->group(function () {
            Route::apiResource('group-types', GroupTypeController::class)->only(['store', 'update', 'destroy']);
        });

        // Groups
        Route::get('/groups/{id}/children', [GroupController::class, 'children']);
        Route::get('/groups/{id}/ancestors', [GroupController::class, 'ancestors']);
        Route::get('/groups/{id}/members', [GroupController::class, 'members']);
        Route::get('/groups/{id}/hierarchy', [GroupController::class, 'hierarchy']);
        Route::apiResource('groups', GroupController::class);

        // Members
        Route::get('/members/search', [MemberController::class, 'search']);
        Route::post('/members/{id}/assign-group', [MemberController::class, 'assignGroup']);
        Route::delete('/members/{id}/remove-group/{groupId}', [MemberController::class, 'removeGroup']);
        Route::get('/members/{id}/photo', [MemberPhotoController::class, 'show'])->whereNumber('id');
        Route::post('/members/{id}/photo', [MemberPhotoController::class, 'store'])->whereNumber('id')->middleware('throttle:30,1');
        Route::delete('/members/{id}/photo', [MemberPhotoController::class, 'destroy'])->whereNumber('id');
        Route::apiResource('members', MemberController::class);

        // Non-Members
        Route::apiResource('non-members', NonMemberController::class);

        // Leaders — index/show for any authenticated leader (scoped reads the
        // app uses). Creating a leader, changing credentials, and granting or
        // revoking roles are admin-only: left ungated, any leader token could
        // self-promote to super-admin or reset another leader's password.
        Route::apiResource('leaders', LeaderController::class)->only(['index', 'show']);
        Route::middleware([CheckRole::class.':admin,super-admin'])->group(function () {
            Route::post('/leaders/{id}/assign-role', [LeaderController::class, 'assignRole']);
            Route::delete('/leaders/{id}/remove-role/{roleId}', [LeaderController::class, 'removeRole']);
            Route::apiResource('leaders', LeaderController::class)->only(['store', 'update', 'destroy']);
        });

        // Attendance
        Route::post('/attendance/submit', [AttendanceController::class, 'submit']);
        Route::get('/attendance/group/{groupId}', [AttendanceController::class, 'groupHistory']);
        Route::get('/attendance/defaulters/{parentGroupId}/{date}', [AttendanceController::class, 'defaulters']);
        Route::get('/attendance/{summaryId}', [AttendanceController::class, 'show']);
        Route::put('/attendance/{summaryId}', [AttendanceController::class, 'update']);
        Route::delete('/attendance/{summaryId}', [AttendanceController::class, 'destroy']);

        // Dashboard
        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/attendance-trends', [DashboardController::class, 'attendanceTrends']);
        Route::get('/dashboard/defaulters', [DashboardController::class, 'defaulters']);

        // Settings — read for any leader; writing a setting is admin-only
        // (settings feed the admin brand/theme and arbitrary keys).
        Route::get('/settings', [SettingController::class, 'index']);
        Route::put('/settings/{key}', [SettingController::class, 'update'])
            ->middleware(CheckRole::class.':admin,super-admin');

        // Birthdays
        Route::get('/birthdays/upcoming', [BirthdayController::class, 'upcoming']);

        // Push Notifications — a leader registers/removes their own device
        // token; broadcasting a notification is admin-only (otherwise any
        // leader could push to the whole leadership).
        Route::post('/push-token', [PushNotificationController::class, 'storeToken']);
        Route::delete('/push-token', [PushNotificationController::class, 'removeToken']);
        Route::post('/notifications/send', [PushNotificationController::class, 'send'])
            ->middleware(CheckRole::class.':admin,super-admin');

        Route::prefix('governor')->middleware([CheckRole::class.':governor'])->group(function () {
            Route::get('dashboard', [GovernorController::class, 'dashboard']);
            Route::get('groups', [GovernorController::class, 'groups']);
            Route::get('groups/{id}', [GovernorController::class, 'groupDetail'])->whereNumber('id');
            Route::get('members', [GovernorController::class, 'members']);
            Route::get('attendance', [GovernorController::class, 'attendance']);
            Route::get('attendance-trends', [GovernorController::class, 'attendanceTrend']);
            Route::get('attendance/pulse', [GovernorController::class, 'attendancePulse']);
            Route::get('first-timers', [GovernorController::class, 'firstTimers']);
        });

        Route::prefix('bishop')->middleware([CheckRole::class.':bishop'])->group(function () {
            Route::get('governors', [BishopController::class, 'governors']);
            Route::get('attendance', [BishopController::class, 'attendance']);
            Route::get('attendance-counter', [BishopController::class, 'attendanceCounter']);
            Route::get('summary', [BishopController::class, 'summary']);
            Route::get('members', [BishopController::class, 'members']);
            Route::get('governors/{govId}/dashboard', [BishopController::class, 'governorDashboard'])->whereNumber('govId');
            Route::get('governors/{govId}/groups', [BishopController::class, 'governorGroups'])->whereNumber('govId');
            Route::get('governors/{govId}/groups/{groupId}', [BishopController::class, 'groupDetail'])->whereNumber('govId')->whereNumber('groupId');
            Route::get('governors/{govId}/attendance', [BishopController::class, 'governorAttendance'])->whereNumber('govId');
        });

        Route::prefix('admin')->middleware([CheckRole::class.':admin,super-admin'])->group(function () {
            Route::get('members', [AdminController::class, 'listMembers']);
            Route::get('members/{id}', [AdminController::class, 'showMember'])->whereNumber('id');
            Route::post('members', [AdminController::class, 'createMember']);
            Route::put('members/{id}', [AdminController::class, 'updateMember'])->whereNumber('id');
            Route::post('members/{id}/photo', [AdminController::class, 'storeMemberPhoto'])->whereNumber('id')->middleware('throttle:30,1');
            Route::put('members/{id}/groups', [AdminController::class, 'updateMemberGroups'])->whereNumber('id');
            Route::delete('members/{id}', [AdminController::class, 'deactivateMember'])->whereNumber('id');

            Route::get('sontas', [AdminController::class, 'listSontas']);
            Route::get('bacentas', [AdminController::class, 'listBacentas']);
            Route::get('bacentas/{id}', [AdminController::class, 'showBacenta'])->whereNumber('id');
            Route::post('bacentas', [AdminController::class, 'createBacenta']);
            Route::put('bacentas/{id}', [AdminController::class, 'updateBacenta'])->whereNumber('id');
            Route::delete('bacentas/{id}', [AdminController::class, 'deactivateBacenta'])->whereNumber('id');

            // Leadership: appoint/relieve a member as cell or ministry leader.
            Route::get('members/{id}/leadership', [AdminController::class, 'memberLeadership'])->whereNumber('id');
            Route::post('members/{id}/leadership', [AdminController::class, 'assignLeadershipRole'])->whereNumber('id');
            Route::delete('members/{id}/leadership/{leaderRoleId}', [AdminController::class, 'removeLeadershipRole'])->whereNumber('id')->whereNumber('leaderRoleId');

            // Which Bacentas have submitted this week.
            Route::get('submissions', [AdminController::class, 'submissions']);
        });

        // BENMP partner registrations, read only (BENMP Admin and Super Admin).
        Route::prefix('benmp')->middleware([CheckRole::class.':benmp-admin,super-admin'])->group(function () {
            Route::get('responses', [BenmpController::class, 'index']);
            Route::get('export-link', [BenmpController::class, 'exportLink'])->middleware('throttle:20,1');
        });

        // Safeguarding concern reports: any leader may send one once the church
        // has a Safeguarding Lead; only the lead lists, opens or deletes them
        // (checked in the controller, not by role).
        Route::prefix('safeguarding')->group(function () {
            Route::get('access', [SafeguardingConcernController::class, 'access']);
            Route::post('reports', [SafeguardingConcernController::class, 'store'])->middleware('throttle:10,1');
            Route::get('reports', [SafeguardingConcernController::class, 'index']);
            Route::get('reports/{id}/pdf', [SafeguardingConcernController::class, 'pdf'])->whereNumber('id')->middleware('throttle:60,1');
            Route::delete('reports/{id}', [SafeguardingConcernController::class, 'destroy'])->whereNumber('id');
        });

        Route::prefix('understanding-campaigns')->middleware([CheckRole::class.':understanding-campaign'])->group(function () {
            Route::get('/', [UnderstandingCampaignController::class, 'index']);
            Route::get('/assignable-groups', [UnderstandingCampaignController::class, 'assignableGroups']);
            Route::patch('/{id}/assign', [UnderstandingCampaignController::class, 'assign'])->whereNumber('id');
        });
    });
});
