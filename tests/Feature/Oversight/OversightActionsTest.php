<?php

namespace Tests\Feature\Oversight;

use App\Http\Controllers\Web\LeaderPasswordController;
use App\Mail\LeaderLoginLink;
use App\Models\AttendanceNotification;
use App\Models\AttendanceSchedule;
use App\Models\Group;
use App\Models\Leader;
use App\Models\Member;
use App\Services\Oversight\OversightActions;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\BuildsOversightFixtures;
use Tests\TestCase;

class OversightActionsTest extends TestCase
{
    use BuildsOversightFixtures;

    private array $antwerp;

    private Group $unled;

    private Leader $spare;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedOversightTypes();
        $this->antwerp = $this->healthyChurch('Antwerp', $this->country('Belgium'));
        $this->unled = $this->bacenta('Unled', $this->antwerp['stream']);
        $this->spare = $this->person('Sam');
        $this->today();
        Http::fake(['exp.host/*' => Http::response(['data' => []])]);
        Mail::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function actions(): OversightActions
    {
        return app(OversightActions::class);
    }

    /** Each action, called with valid arguments. */
    private function calls(): array
    {
        return [
            'assignGroupLeader' => fn () => $this->actions()->assignGroupLeader($this->unled->id, $this->spare->id),
            'sendLoginLink' => fn () => $this->actions()->sendLoginLink($this->spare->id),
            'updateSchedule' => fn () => $this->actions()->updateSchedule($this->antwerp['stream']->id,
                [['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:30', 'role_definition_id' => $this->cellLeaderRole->id]]),
            'updateMemberContact' => fn () => $this->actions()->updateMemberContact($this->spare->member_id, '+32 470 12 34 56', null),
            'remindNotSent' => fn () => $this->actions()->remindNotSent([$this->antwerp['bacentas'][0]->id]),
        ];
    }

    public function test_every_action_is_refused_without_the_oversee_gate(): void
    {
        $scoped = $this->admin($this->antwerp['church']);

        foreach ($this->calls() as $name => $call) {
            foreach ([null, $scoped] as $user) {
                $user ? $this->actingAs($user) : auth()->logout();
                try {
                    $call();
                    $this->fail("{$name} ran for ".($user ? 'a country admin' : 'nobody'));
                } catch (AuthorizationException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        $this->assertNull($this->unled->fresh()->leader_id);
        Mail::assertNothingSent();
        Http::assertNothingSent();
        $this->assertSame(0, Activity::inLog('oversight')->count());
    }

    public function test_an_app_leader_login_is_refused_too(): void
    {
        $this->actingAs($this->spare);
        $this->expectException(AuthorizationException::class);
        $this->actions()->assignGroupLeader($this->unled->id, $this->spare->id);
    }

    public function test_every_action_works_for_an_overseer_and_for_the_group_wide_admin_and_is_logged(): void
    {
        foreach ([$this->overseer(), $this->admin()] as $user) {
            $this->actingAs($user);
            AttendanceNotification::query()->delete();

            foreach ($this->calls() as $name => $call) {
                $before = Activity::inLog('oversight')->count();
                $result = $call();

                $this->assertTrue(is_string($result) || is_int($result), $name);
                $entry = Activity::inLog('oversight')->latest('id')->first();
                $this->assertSame($before + 1, Activity::inLog('oversight')->count(), "{$name} wrote no log entry");
                $this->assertTrue($entry->causer->is($user), "{$name} logged the wrong causer");
            }
        }
    }

    public function test_assign_group_leader(): void
    {
        $this->actingAs($this->overseer());

        $message = $this->actions()->assignGroupLeader($this->unled->id, $this->spare->id);

        $this->assertSame('Sam Test now leads Unled.', $message);
        $this->assertSame($this->spare->id, $this->unled->fresh()->leader_id);
        $log = Activity::inLog('oversight')->latest('id')->first();
        $this->assertTrue($log->subject->is($this->unled));
        $this->assertSame($this->spare->id, $log->properties['leader_id']);
    }

    public function test_assign_group_leader_refuses_missing_records_and_countries(): void
    {
        $this->actingAs($this->overseer());
        $deleted = $this->person('Del');
        $deleted->delete();

        foreach ([
            [999999, $this->spare->id],
            [$this->unled->id, 999999],
            [$this->unled->id, $deleted->id],
            [$this->antwerp['church']->parent_id, $this->spare->id],
        ] as [$group, $leader]) {
            try {
                $this->actions()->assignGroupLeader($group, $leader);
                $this->fail("assigned {$leader} to {$group}");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNull($this->unled->fresh()->leader_id);
    }

    public function test_send_login_link_emails_a_link_and_never_a_password(): void
    {
        $this->actingAs($this->overseer());
        $this->spare->update(['is_active' => false]);
        $hash = $this->spare->fresh()->password;

        $message = $this->actions()->sendLoginLink($this->spare->id);

        $email = $this->spare->member->email;
        $this->assertSame("Login link emailed to Sam Test at {$email}. Their login was off, so it is on again.", $message);
        $this->assertTrue($this->spare->fresh()->is_active);
        $this->assertSame($hash, $this->spare->fresh()->password, 'sending the link must not touch the password');

        Mail::assertSent(LeaderLoginLink::class, function (LeaderLoginLink $mail) use ($email) {
            $body = $mail->render();

            return $mail->hasTo($email)
                && str_contains($body, $mail->url)
                && str_contains($mail->url, 'signature=')
                && str_contains($body, $this->spare->username)
                && ! str_contains(strtolower($body), 'password:');
        });
    }

    public function test_send_login_link_needs_an_email(): void
    {
        $this->actingAs($this->overseer());
        $this->spare->member->update(['email' => null]);

        $this->expectException(ValidationException::class);
        try {
            $this->actions()->sendLoginLink($this->spare->id);
        } finally {
            Mail::assertNothingSent();
        }
    }

    public function test_the_login_link_sets_a_password_once_and_expires(): void
    {
        $this->withoutMiddleware([InitializeTenancyByDomain::class, PreventAccessFromCentralDomains::class]);
        $url = LeaderPasswordController::linkFor($this->spare);

        $this->get($url)->assertOk()->assertSee($this->spare->username)->assertSee('Set your Flock password');

        // Not signed, or tampered with: refused.
        $this->get(route('leader.password.edit', ['leader' => $this->spare->id, 'v' => 'x']))->assertForbidden();
        $this->get(str_replace('leader/password/'.$this->spare->id, 'leader/password/'.$this->antwerp['pastor']->id, $url))->assertForbidden();

        $this->post($url, ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'a-good-one-42', 'password_confirmation' => 'a-good-one-42'])
            ->assertOk()->assertSee('Password set');

        $this->assertTrue(Hash::check('a-good-one-42', $this->spare->fresh()->password));

        // Used once: dead.
        $this->get($url)->assertForbidden();
        $this->post($url, ['password' => 'another-one-42', 'password_confirmation' => 'another-one-42'])->assertForbidden();

        // A fresh link expires after an hour.
        $late = LeaderPasswordController::linkFor($this->spare->fresh());
        Carbon::setTestNow(now()->addMinutes(LeaderPasswordController::LINK_MINUTES + 1));
        $this->get($late)->assertForbidden();
    }

    public function test_update_schedule_replaces_the_streams_times(): void
    {
        $this->actingAs($this->overseer());
        $old = AttendanceSchedule::where('stream_group_id', $this->antwerp['stream']->id)->pluck('id');

        $message = $this->actions()->updateSchedule($this->antwerp['church']->id, [
            ['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:30', 'role_definition_id' => $this->cellLeaderRole->id],
            ['day_of_week' => 4, 'start_time' => '19:00', 'end_time' => '21:00', 'role_definition_id' => $this->cellLeaderRole->id],
        ]);

        $this->assertSame('Attendance times saved for Antwerp Stream (2 services).', $message);
        $this->assertSame(2, AttendanceSchedule::where('stream_group_id', $this->antwerp['stream']->id)->where('is_active', true)->count());
        // Switched off, not deleted.
        $this->assertSame($old->count(), AttendanceSchedule::whereIn('id', $old)->where('is_active', false)->count());
    }

    public function test_update_schedule_uses_the_schedule_rules(): void
    {
        $this->actingAs($this->overseer());
        $row = ['day_of_week' => 0, 'start_time' => '10:00', 'end_time' => '12:00', 'role_definition_id' => $this->cellLeaderRole->id];

        foreach ([
            [],
            [[...$row, 'day_of_week' => 7]],
            [[...$row, 'start_time' => '25:00']],
            [[...$row, 'end_time' => '09:00']],
            [[...$row, 'role_definition_id' => 999999]],
        ] as $bad) {
            try {
                $this->actions()->updateSchedule($this->antwerp['stream']->id, $bad);
                $this->fail('accepted '.json_encode($bad));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        // A Bacenta is not a stream, and a church with two streams is ambiguous.
        $this->stream('Second Stream', $this->antwerp['church']);
        foreach ([$this->unled->id, $this->antwerp['church']->id] as $group) {
            try {
                $this->actions()->updateSchedule($group, [$row]);
                $this->fail("accepted group {$group}");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2, AttendanceSchedule::where('is_active', true)->count());
    }

    public function test_update_member_contact_adds_but_never_clears(): void
    {
        $this->actingAs($this->overseer());
        $member = Member::factory()->create(['phone_number' => '0123 456', 'email' => null]);

        $this->assertSame("Saved {$member->full_name}'s email.", $this->actions()->updateMemberContact($member->id, null, ' New@Example.test '));
        $member->refresh();
        $this->assertSame('0123 456', $member->phone_number);
        $this->assertSame('new@example.test', $member->email);

        $this->actions()->updateMemberContact($member->id, '+44 7700 900123', '');
        $member->refresh();
        $this->assertSame('+44 7700 900123', $member->phone_number);
        $this->assertSame('new@example.test', $member->email);

        $taken = Member::factory()->create(['email' => 'taken@example.test']);
        foreach ([[null, null], [null, 'not-an-email'], [null, 'taken@example.test'], ['call me', null]] as [$phone, $email]) {
            try {
                $this->actions()->updateMemberContact($member->id, $phone, $email);
                $this->fail('accepted '.json_encode([$phone, $email]));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('new@example.test', $member->fresh()->email);
    }

    public function test_remind_not_sent_reaches_bacenta_leaders_at_most_once_a_day(): void
    {
        $this->actingAs($this->overseer());
        [$a, $b] = $this->antwerp['bacentas'];

        $ids = [$a->id, $b->id, $this->antwerp['stream']->id, 999999];
        $this->assertSame(2, $this->actions()->remindNotSent($ids));
        Http::assertSentCount(2);

        // Same day: nothing more goes out.
        $this->assertSame(0, $this->actions()->remindNotSent($ids));
        Http::assertSentCount(2);

        // Next day: allowed again.
        Carbon::setTestNow(now()->addDay());
        $this->assertSame(1, $this->actions()->remindNotSent([$a->id]));
        Http::assertSentCount(3);

        Http::assertSent(fn ($request) => str_contains(json_encode($request->data()), 'Please send this week'));
    }

    public function test_a_reminder_nobody_received_does_not_use_up_the_day(): void
    {
        $this->actingAs($this->overseer());
        $noApp = $this->person('Nia', [], app: false);
        $this->unled->update(['leader_id' => $noApp->id]);

        $this->assertSame(0, $this->actions()->remindNotSent([$this->unled->id]));
        $this->assertSame(0, AttendanceNotification::count());
    }
}
