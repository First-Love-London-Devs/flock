<?php

namespace App\Services\Oversight;

/**
 * The fixes an Overseer can make from the Oversight pages.
 *
 * Every method:
 *   - checks Gate 'oversee' itself (throws AuthorizationException if not),
 *     so a page forgetting to check cannot open a hole;
 *   - writes an activity log entry (log name "oversight") with the signed-in
 *     user as causer;
 *   - returns a short plain message to show the Overseer.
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
    /**
     * Put a leader in charge of a group (groups.leader_id). Used for Bacentas
     * with no leader. The leader must exist and not be deleted.
     */
    public function assignGroupLeader(int $groupId, int $leaderId): string
    {
        return '';
    }

    /**
     * Email the leader a link to set (or reset) their Flock password.
     *
     * If their login is switched off it is switched back on, since they lead
     * something and need it. The link goes to their member record's email,
     * is signed, expires after 60 minutes and stops working once used.
     * Never shows, sets or returns a password.
     */
    public function sendLoginLink(int $leaderId): string
    {
        return '';
    }

    /**
     * Replace the attendance times for one stream group.
     *
     * $schedule is a list of rows, same fields as the Attendance Schedules
     * admin form:
     *   [['day_of_week' => 0-6 (0 = Sunday), 'start_time' => 'HH:MM',
     *     'end_time' => 'HH:MM' (after start), 'role_definition_id' => int], ...]
     * $groupId must be a stream (group type slug "stream"). Existing rows for
     * that stream are switched off (is_active false), not deleted.
     */
    public function updateSchedule(int $groupId, array $schedule): string
    {
        return '';
    }

    /**
     * Fill in a member's phone and/or email. Null leaves that field as it is;
     * this only adds or corrects, it never clears a contact.
     */
    public function updateMemberContact(int $memberId, ?string $phone, ?string $email): string
    {
        return '';
    }

    /**
     * Push a "please send your attendance" reminder to the leaders of these
     * Bacentas. At most once per group per day: groups already reminded today
     * are skipped. Non-Bacenta ids are ignored.
     *
     * @param  list<int>  $groupIds
     * @return int how many groups were reminded
     */
    public function remindNotSent(array $groupIds): int
    {
        return 0;
    }
}
