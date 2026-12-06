<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Leader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/**
 * Where a leader sets (or resets) their own Flock password, from a link an
 * Oversight or an Overseer had emailed to them (OversightActions::sendLoginLink).
 *
 * The link is a Laravel signed URL that expires after LINK_MINUTES, and it
 * carries a fingerprint of the leader's current password hash, so it stops
 * working the moment the password changes: once used, it is dead. Nobody but
 * the leader ever sees or chooses the password. Setting it signs the leader
 * out of every app session they had, so a lost phone stops working.
 */
class LeaderPasswordController extends Controller
{
    public const LINK_MINUTES = 60;

    public static function linkFor(Leader $leader): string
    {
        return URL::temporarySignedRoute('leader.password.edit', now()->addMinutes(self::LINK_MINUTES), [
            'leader' => $leader->id,
            'v' => self::fingerprint($leader),
        ]);
    }

    /** Changes whenever the password does. Not secret on its own: the URL signature is. */
    public static function fingerprint(Leader $leader): string
    {
        return substr(hash_hmac('sha256', (string) $leader->getAuthPassword(), (string) config('app.key')), 0, 20);
    }

    public function edit(Request $request, int $leader)
    {
        $found = $this->leaderFor($request, $leader);

        return view('leader-password', ['leader' => $found, 'action' => $request->fullUrl()]);
    }

    public function update(Request $request, int $leader)
    {
        $found = $this->leaderFor($request, $leader);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        // Signing out every old session (a lost phone) below must not make a
        // leader who signed in before last_login_at existed look brand new.
        $found->last_login_at ??= Leader::newestTokenTimes([$found->id])[$found->id] ?? null;

        $found->password = $data['password']; // hashed by the model
        $found->is_active = true;
        $found->save();

        // New password, so any app still signed in under the old one is out.
        $found->tokens()->delete();

        activity('oversight')->performedOn($found)->causedBy($found)->log('Leader set their password from a login link');

        return view('leader-password', ['leader' => $found, 'done' => true]);
    }

    private function leaderFor(Request $request, int $id): Leader
    {
        $leader = Leader::find($id);

        abort_unless($leader && hash_equals(self::fingerprint($leader), (string) $request->query('v')), 403,
            'This link has already been used. Ask for a new one.');

        return $leader;
    }
}
