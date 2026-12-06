<?php

namespace App\Filament\Concerns;

use App\Models\User;

/**
 * For custom panel pages an Overseer must not open. Hides the page from the
 * sidebar and refuses it with a 403 if the URL is typed in.
 *
 * Resources do not need this: the Gate::before rule in AuthServiceProvider
 * already refuses an Overseer every resource except Roles.
 */
trait HiddenFromOverseers
{
    public static function canAccess(): bool
    {
        return ! User::currentIsOverseer();
    }
}
