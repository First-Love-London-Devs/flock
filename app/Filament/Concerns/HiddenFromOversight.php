<?php

namespace App\Filament\Concerns;

use App\Models\User;

/**
 * For custom panel pages the Oversight and Overseer roles must not open.
 * Hides the page from the sidebar and refuses it with a 403 if the URL is
 * typed in.
 *
 * Resources do not need this: the Gate::before rule in AuthServiceProvider
 * already refuses both roles every resource except Roles.
 */
trait HiddenFromOversight
{
    public static function canAccess(): bool
    {
        return ! User::currentHasOversightAccess();
    }
}
