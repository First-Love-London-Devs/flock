Hello {!! $leader->member?->first_name ?? $leader->username !!},

Here is your login for the {!! $churchName !!} Flock app.

Username: {!! $leader->username !!}

Set your password here (the link works once, for {!! \App\Http\Controllers\Web\LeaderPasswordController::LINK_MINUTES !!} minutes):
{!! $url !!}

Then open the Flock app and sign in with your username and new password.

If you did not expect this, you can ignore this email.
