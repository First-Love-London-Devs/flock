<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/**
 * Where a web admin (a tenant User, the Filament panel login) sets their own
 * password, from a link emailed by `flock:admin-login-link`. The panel has no
 * forgot-password, and nobody should ever have to write a password down.
 *
 * Works like LeaderPasswordController: a Laravel signed URL that expires after
 * LINK_MINUTES and carries a fingerprint of the current password hash, so it
 * stops working the moment the password changes. Once used, it is dead.
 */
class AdminPasswordController extends Controller
{
    public const LINK_MINUTES = 60;

    public static function linkFor(User $user): string
    {
        return URL::temporarySignedRoute('admin.password.edit', now()->addMinutes(self::LINK_MINUTES), [
            'user' => $user->id,
            'v' => self::fingerprint($user),
        ]);
    }

    /** Changes whenever the password does. Not secret on its own: the URL signature is. */
    public static function fingerprint(User $user): string
    {
        return substr(hash_hmac('sha256', 'admin|'.$user->getAuthPassword(), (string) config('app.key')), 0, 20);
    }

    public function edit(Request $request, int $user)
    {
        $found = $this->userFor($request, $user);

        return view('admin-password', ['user' => $found, 'action' => $request->fullUrl()]);
    }

    public function update(Request $request, int $user)
    {
        $found = $this->userFor($request, $user);

        $data = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $found->password = $data['password']; // hashed by the model
        $found->setRememberToken(null);       // "remember me" on an old device stops working
        $found->save();

        activity('oversight')->performedOn($found)->causedBy($found)->log('Admin set their password from a login link');

        return view('admin-password', ['user' => $found, 'done' => true, 'loginUrl' => url('/admin/login')]);
    }

    private function userFor(Request $request, int $id): User
    {
        $user = User::find($id);

        abort_unless($user && hash_equals(self::fingerprint($user), (string) $request->query('v')), 403,
            'This link has already been used. Ask for a new one.');

        return $user;
    }
}
