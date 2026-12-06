Hello {!! $user->name !!},

Here is your login for the {!! $churchName !!} Flock web admin.

Email: {!! $user->email !!}

Set your password here (the link works once, for {!! \App\Http\Controllers\Web\AdminPasswordController::LINK_MINUTES !!} minutes):
{!! $url !!}

Then sign in to the web admin with your email and new password.

If you did not expect this, you can ignore this email.
