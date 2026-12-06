@extends('layouts.public')

@section('title', 'Set your password')

@section('content')
    <div class="card" style="max-width: 28rem; margin: 0 auto;">
        @if (! empty($done))
            <h3>Password set</h3>
            <p>You can now sign in to the Flock web admin with your email <strong>{{ $user->email }}</strong> and the password you just chose.</p>
            <p style="margin-top: 1rem;"><a href="{{ $loginUrl }}"
                style="display: inline-block; padding: .6rem 1.2rem; border-radius: .5rem; background: #1a1a2e; color: #fff; font-weight: 600; text-decoration: none;">Go to sign in</a></p>
        @else
            <h3>Set your Flock admin password</h3>
            <p style="margin-bottom: 1rem;">You sign in with <strong>{{ $user->email }}</strong>. Choose a password of at least 8 characters.</p>

            @if ($errors->any())
                <p style="color: #b91c1c; margin-bottom: 1rem;">{{ $errors->first() }}</p>
            @endif

            <form method="POST" action="{{ $action }}">
                @csrf
                <p><label for="password">New password</label><br>
                    <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8"
                        style="width: 100%; padding: .5rem; border: 1px solid #d1d5db; border-radius: .5rem;"></p>
                <p style="margin-top: .75rem;"><label for="password_confirmation">Type it again</label><br>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="8"
                        style="width: 100%; padding: .5rem; border: 1px solid #d1d5db; border-radius: .5rem;"></p>
                <p style="margin-top: 1rem;"><button type="submit"
                    style="padding: .6rem 1.2rem; border: 0; border-radius: .5rem; background: #1a1a2e; color: #fff; font-weight: 600;">Set password</button></p>
            </form>
        @endif
    </div>
@endsection
