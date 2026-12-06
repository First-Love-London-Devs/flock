<?php

namespace App\Services\Oversight;

use App\Http\Controllers\Web\LeaderPasswordController;
use App\Mail\LeaderLoginLink;
use App\Models\AttendanceNotification;
use App\Models\AttendanceSchedule;
use App\Models\Group;
use App\Models\GroupType;
use App\Models\Leader;
use App\Models\LeaderRole;
use App\Models\Member;
use App\Models\Setting;
use App\Services\PushNotificationService;
use App\Support\Oversight\OversightScope;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The fixes the Oversight and Overseer roles can make from the Oversight
 * pages. Both get the same fixes; an Overseer only inside their own churches.
 *
 * Every method:
 *   - checks Gate 'oversee' itself (throws AuthorizationException if not),
 *     so a page forgetting to check cannot open a hole;
 *   - checks the target (group, leader or member) is in the caller's reach
 *     (OversightScope) and refuses with a plain ValidationException message
 *     if not; remindNotSent quietly leaves out groups outside it;
 *   - writes an activity log entry (log name "oversight") with the signed-in
 *     user as causer;
 *   - returns a short plain message to show on the page.
 *
 * Bad input (unknown ids, invalid schedule, a member with no email for a
 * login link) throws ValidationException with a plain message.
 *
 * Role fixes are not here: they use People > Roles (incl. Needs fixing).
 * Nothing here deletes or restores anything, touches attendance numbers, or
 * creates, moves or deletes groups.
 */
class OversightActions
{
    /** attendance_notifications.notification_type for the reminders sent from here. */
    public const REMINDER_TYPE = 'oversight_reminder';

    public function __construct(private PushNotificationService $push) {}

    /**
     * Put a leader in charge of a group (groups.leader_id). Used for Bacentas
     * with no leader, and for a church with no pastor. The leader must exist
     * and not be deleted. A country group cannot be given a leader here.
     *
     * $sendLoginLink: also email them a login link (the tick in the assign
     * box). The leader is assigned either way; if the link cannot go (no
     * email, or one already went today) the message says so.
     */
    public function assignGroupLeader(int $groupId, int $leaderId, bool $sendLoginLink = false): string
    {
        $this->authorize();

        $group = Group::find($groupId) ?? $this->fail('group', 'That group no longer exists.');
        $leader = Leader::with('member')->find($leaderId) ?? $this->fail('leader', 'That leader no longer exists.');

        $this->assertGroupInScope($group);
        $this->assertLeaderInScope($leader);

        if ($group->groupType?->slug === 'country') {
            $this->fail('group', 'A country is not led from here. Pick a church or a group in one.');
        }

        $previous = $group->leader_id;
        $group->update(['leader_id' => $leader->id]);

        $name = $this->leaderName($leader);
        $this->log($group, "Made {$name} the leader of {$group->name}", ['leader_id' => $leader->id, 'previous_leader_id' => $previous]);

        $message = "{$name} now leads {$group->name}.";

        if ($sendLoginLink) {
            [$status, $note] = $this->emailLoginLink($leader);
            $message .= $status === 'sent' ? " {$note}" : " Login link not sent: {$note}";
        }

        return $message;
    }

    /**
     * Email a leader (or a list of leaders, for "Send login links to all") a
     * link to set or reset their Flock password.
     *
     * If a leader's login is switched off it is switched back on, since they
     * lead something and need it. The link goes to their member record's
     * email, is signed, expires after 60 minutes and stops working once used.
     * At most one link per leader per day (church timezone), however often
     * the button is pressed; leaders.login_link_sent_at records when it went.
     * Never shows, sets or returns a password.
     *
     * One id: throws ValidationException if the link cannot go (no email,
     * already sent today, leader gone). A list: sends what it can and the
     * message sums up the rest; unknown ids are skipped.
     *
     * @param  int|list<int>  $leaderIds
     */
    public function sendLoginLink(int|array $leaderIds): string
    {
        $this->authorize();

        if (is_int($leaderIds)) {
            $leader = Leader::with('member')->find($leaderIds) ?? $this->fail('leader', 'That leader no longer exists.');
            $this->assertLeaderInScope($leader);
            [$status, $message] = $this->emailLoginLink($leader);

            return $status === 'sent' ? $message : $this->fail($status === 'no_email' ? 'email' : 'leader', $message);
        }

        $ids = array_values(array_unique(array_map('intval', $leaderIds)));
        $leaders = Leader::with('member')->whereIn('id', $ids)->get();

        // Leaders outside an Overseer's churches are refused, not emailed.
        $outside = $leaders->reject(fn (Leader $l) => OversightScope::hasLeader($l));
        if ($outside->isNotEmpty()) {
            $this->fail('leader', $this->notYours($outside->map(fn (Leader $l) => $this->leaderName($l))->implode(', ')));
        }

        $sent = 0;
        $already = 0;
        $noEmail = [];
        foreach ($leaders as $leader) {
            [$status] = $this->emailLoginLink($leader);
            match ($status) {
                'sent' => $sent++,
                'already' => $already++,
                'no_email' => $noEmail[] = $this->leaderName($leader),
            };
        }

        $parts = [$sent === 1 ? 'Login link emailed to 1 leader.' : "Login links emailed to {$sent} leaders."];
        if ($already) {
            $parts[] = $already === 1 ? '1 already had one today.' : "{$already} already had one today.";
        }
        if ($noEmail) {
            $parts[] = (count($noEmail) === 1 ? '1 has no email: ' : count($noEmail).' have no email: ')
                .implode(', ', $noEmail).'. Add one first.';
        }

        return implode(' ', $parts);
    }

    /**
     * Send one leader their login link, unless they have no email or already
     * had one today.
     *
     * @return array{0: 'sent'|'already'|'no_email', 1: string}
     */
    private function emailLoginLink(Leader $leader): array
    {
        $name = $this->leaderName($leader);
        $email = $leader->member?->email;

        if (blank($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['no_email', "{$name} has no email address. Add one first, then send the link."];
        }

        // Claim today's link first, in one UPDATE, so two presses (or two
        // people with oversight) at once cannot both send.
        $previous = $leader->login_link_sent_at;
        $now = now();
        $claimed = Leader::whereKey($leader->id)
            ->where(fn ($q) => $q->whereNull('login_link_sent_at')->orWhere('login_link_sent_at', '<', $this->startOfToday()))
            ->update(['login_link_sent_at' => $now]);

        if (! $claimed) {
            $at = $leader->fresh()?->login_link_sent_at?->setTimezone($this->timezone())->format('H:i');

            return ['already', "A login link already went to {$name} today".($at ? " at {$at}" : '').'. They can use that one, or try again tomorrow.'];
        }

        $turnedOn = ! $leader->is_active;
        if ($turnedOn) {
            $leader->update(['is_active' => true]);
        }

        try {
            Mail::to($email)->send(new LeaderLoginLink(
                $leader,
                LeaderPasswordController::linkFor($leader),
                (string) Setting::get('church_name', tenant('church_name') ?? 'Flock'),
            ));
        } catch (\Throwable $e) {
            // It did not go, so it does not use up today.
            Leader::whereKey($leader->id)->update(['login_link_sent_at' => $previous]);
            throw $e;
        }

        $leader->login_link_sent_at = $now;
        $this->log($leader, 'Sent a login link', ['email' => $email, 'login_turned_on' => $turnedOn]);

        return ['sent', "Login link emailed to {$name} at {$email}."
            .($turnedOn ? ' Their login was off, so it is on again.' : '')];
    }

    /**
     * Replace the attendance times for one stream group.
     *
     * $schedule is a list of rows, same fields as the Attendance Schedules
     * admin form (validated by AttendanceSchedule::rules()):
     *   [['day_of_week' => 0-6 (0 = Sunday), 'start_time' => 'HH:MM',
     *     'end_time' => 'HH:MM' (after start), 'role_definition_id' => int], ...]
     * $groupId is a stream (group type slug "stream"), or a church with
     * exactly one stream, which is then used. Existing rows for that stream
     * are switched off (is_active false), not deleted.
     */
    public function updateSchedule(int $groupId, array $schedule): string
    {
        $this->authorize();

        $stream = $this->streamFor($groupId);

        $rows = Validator::make(['schedule' => $schedule], [
            'schedule' => ['required', 'array', 'min:1', 'max:14'],
            ...AttendanceSchedule::rules('schedule.*.'),
        ], [
            'schedule.required' => 'Add at least one service time.',
            'schedule.*.end_time.after' => 'Each service must end after it starts.',
        ])->validate()['schedule'];

        DB::transaction(function () use ($stream, $rows) {
            AttendanceSchedule::where('stream_group_id', $stream->id)->where('is_active', true)->update(['is_active' => false]);

            foreach ($rows as $row) {
                AttendanceSchedule::create([
                    'stream_group_id' => $stream->id,
                    'role_definition_id' => (int) $row['role_definition_id'],
                    'day_of_week' => (int) $row['day_of_week'],
                    'start_time' => $row['start_time'],
                    'end_time' => $row['end_time'],
                    'is_active' => true,
                ]);
            }
        });

        $this->log($stream, "Set the attendance times for {$stream->name}", ['schedule' => array_values($rows)]);

        $n = count($rows);

        return "Attendance times saved for {$stream->name} ({$n} ".($n === 1 ? 'service' : 'services').').';
    }

    /**
     * Fill in a member's phone and/or email. Null (or blank) leaves that
     * field as it is; this adds or corrects a contact, it never clears one.
     */
    public function updateMemberContact(int $memberId, ?string $phone, ?string $email): string
    {
        $this->authorize();

        $member = Member::find($memberId) ?? $this->fail('member', 'That member no longer exists.');

        if (! OversightScope::hasMember($member)) {
            $this->fail('member', $this->notYours($member->full_name));
        }

        $changes = array_filter([
            'phone_number' => filled($phone) ? trim($phone) : null,
            'email' => filled($email) ? mb_strtolower(trim($email)) : null,
        ], fn ($v) => $v !== null);

        if (! $changes) {
            $this->fail('phone', 'Give a phone number or an email.');
        }

        Validator::make($changes, [
            'phone_number' => ['sometimes', 'string', 'max:50', 'regex:/^[0-9+()\-.\s]{5,}$/'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('members', 'email')->ignore($member->id)],
        ], [
            'phone_number.regex' => 'That does not look like a phone number.',
            'email.unique' => 'Another member already has that email.',
        ])->validate();

        $before = $member->only(array_keys($changes));
        $member->update($changes);

        $this->log($member, "Updated the contact details of {$member->full_name}", ['old' => $before, 'new' => $changes]);

        $what = implode(' and ', array_map(fn ($k) => $k === 'email' ? 'email' : 'phone', array_keys($changes)));

        return "Saved {$member->full_name}'s {$what}.";
    }

    /**
     * Push a "please send your attendance" reminder to the leaders of these
     * Bacentas. At most once per group per day: groups already reminded today
     * are skipped. Non-Bacenta ids, and for an Overseer Bacentas outside
     * their churches, are ignored.
     *
     * @param  list<int>  $groupIds
     * @return int how many groups were reminded
     */
    public function remindNotSent(array $groupIds): int
    {
        $this->authorize();

        $ids = array_values(array_unique(array_map('intval', $groupIds)));
        $scope = OversightScope::ids();
        $bacentas = Group::whereIn('id', $scope === null ? $ids : array_values(array_intersect($ids, $scope)))
            ->whereIn('group_type_id', GroupType::bacentaTypeIds())
            ->where('is_active', true)
            ->get(['id', 'name', 'leader_id']);

        $today = Carbon::now($this->timezone())->toDateString();
        $sent = 0;
        $reminded = [];

        foreach ($bacentas as $bacenta) {
            // Claim today's slot first: the unique key makes this safe against
            // two people pressing the button at once.
            try {
                $marker = AttendanceNotification::markAsSent($bacenta->id, $today, 0, $bacenta->leader_id, self::REMINDER_TYPE);
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $leaderIds = LeaderRole::where('group_id', $bacenta->id)->where('is_active', true)->pluck('leader_id')
                ->push($bacenta->leader_id)->filter()->unique();

            $delivered = false;
            foreach ($leaderIds as $leaderId) {
                $result = $this->push->sendToLeader((int) $leaderId, 'Attendance not sent yet',
                    "Please send this week's attendance for {$bacenta->name}.",
                    ['type' => 'attendance_reminder', 'group_id' => $bacenta->id]);
                $delivered = $delivered || ($result['success'] ?? false);
            }

            if (! $delivered) {
                // Nobody got it (no app installed), so it does not use up today.
                $marker->delete();

                continue;
            }

            $sent++;
            $reminded[] = $bacenta->id;
        }

        if ($bacentas->isNotEmpty()) {
            activity('oversight')->causedBy(auth()->user())
                ->withProperties(['asked' => $ids, 'reminded' => $reminded])
                ->log("Reminded {$sent} Bacenta ".($sent === 1 ? 'leader' : 'leaders').' to send attendance');
        }

        return $sent;
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function authorize(): void
    {
        Gate::authorize('oversee');
    }

    private function assertGroupInScope(Group $group): void
    {
        if (! OversightScope::hasGroup($group)) {
            $this->fail('group', $this->notYours($group->name));
        }
    }

    private function assertLeaderInScope(Leader $leader): void
    {
        if (! OversightScope::hasLeader($leader)) {
            $this->fail('leader', $this->notYours($this->leaderName($leader)));
        }
    }

    private function notYours(string $what): string
    {
        return "{$what} is not in your churches, so you cannot change it from here.";
    }

    private function log(Model $subject, string $description, array $properties = []): void
    {
        activity('oversight')
            ->causedBy(auth()->user())
            ->performedOn($subject)
            ->withProperties($properties)
            ->log($description);
    }

    private function timezone(): string
    {
        return tenant()?->getTimezone() ?? config('church.timezone', 'Europe/London');
    }

    /** Midnight today in the church's timezone, as an app-timezone time for comparing stored times. */
    private function startOfToday(): Carbon
    {
        return Carbon::now($this->timezone())->startOfDay()->setTimezone(config('app.timezone'));
    }

    private function streamFor(int $groupId): Group
    {
        $group = Group::with('groupType')->find($groupId) ?? $this->fail('group', 'That group no longer exists.');
        $this->assertGroupInScope($group);

        if ($group->groupType?->slug === 'stream') {
            return $group;
        }

        $streams = Group::whereIn('id', $group->descendantIds())
            ->whereHas('groupType', fn ($q) => $q->where('slug', 'stream'))
            ->get();

        return $streams->count() === 1
            ? $streams->first()
            : $this->fail('group', $streams->isEmpty()
                ? "{$group->name} has no stream to set times on."
                : "{$group->name} has more than one stream. Pick the stream.");
    }

    private function leaderName(Leader $leader): string
    {
        return $leader->member?->full_name ?? $leader->username;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
