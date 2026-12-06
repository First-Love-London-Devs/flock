<?php

namespace App\Filament\Pages\Oversight;

use App\Filament\Resources\LeaderRoleResource;
use Illuminate\Support\Str;

/**
 * The to-fix list: per church, exactly what is missing, the easy next step and
 * a button to where it is fixed. Read live from OversightReport::toFix() on
 * every load, so an item drops off as soon as it is fixed.
 */
class ToFix extends OversightPage
{
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'To fix';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'To fix';

    protected static ?string $slug = 'oversight/to-fix';

    protected static string $view = 'filament.oversight.to-fix';

    public function getSubheading(): ?string
    {
        return static::withScopeLabel('Worst first. Each item goes away by itself once it is fixed.');
    }

    public function getBreadcrumbs(): array
    {
        return [Overview::getUrl() => 'Oversight', 'To fix'];
    }

    public function data(): array
    {
        return $this->report()->toFix();
    }

    /**
     * Words and a link for one item.
     *
     * @return array{title: string, step: string, url: ?string, button: ?string}
     */
    public static function describe(array $item, array $church): array
    {
        $n = (int) ($item['count'] ?? 0);
        $name = $church['name'];
        $tab = fn (string $tab) => Church::getUrl(['church' => $church['group_id'], 'tab' => $tab]);
        $plural = fn (string $word) => Str::plural($word, $n);

        return match ($item['kind']) {
            'roles' => [
                'title' => "{$n} ".$plural('role').' '.($n === 1 ? 'needs' : 'need').' a group picked',
                'step' => 'In Roles > Needs fixing, open each one and pick the group below, or remove it if it is a leftover.',
                'url' => Church::rolesNeedsFixingUrl(), 'button' => 'Open Roles > Needs fixing',
            ],
            'no_pastor' => [
                'title' => 'No pastor',
                'step' => filled($item['suggest'] ?? null)
                    ? "Fixing {$item['suggest']}'s Pastor role above (set it to {$name}) also fixes this."
                    : "In Roles, give the pastor a Pastor role on {$name}.",
                'url' => filled($item['suggest'] ?? null) ? null : LeaderRoleResource::getUrl('index'),
                'button' => filled($item['suggest'] ?? null) ? null : 'Open Roles',
            ],
            'no_admin' => [
                'title' => 'No admin',
                'step' => 'Only the main web admin can make someone an admin. Pick who it should be and ask them to set it.',
                'url' => null, 'button' => null,
            ],
            'no_schedule' => [
                'title' => 'No service times set',
                'step' => 'Press Set schedule and add each service (for example Sunday 11:30). Leaders are then reminded at the right time.',
                'url' => $tab('setup'), 'button' => 'Set service times',
            ],
            'no_login' => [
                'title' => "{$n} ".$plural('leader').' with login switched off',
                'step' => 'Send login link switches their login back on and emails them a link to set a password.',
                'url' => $tab('leaders'), 'button' => 'Send login link',
            ],
            'attendance' => [
                'title' => "{$item['sent']} of {$item['expected']} Bacentas sent Sunday attendance",
                'step' => 'Press Remind all not sent to push a reminder to each leader who has not sent.',
                'url' => $tab('attendance'), 'button' => 'Send reminders',
            ],
            'no_leader' => [
                'title' => "{$n} ".$plural('Bacenta').' with no leader',
                'step' => 'Press Assign leader next to each one and pick who leads it.',
                'url' => $tab('setup'), 'button' => 'Assign leaders',
            ],
            'never_signed_in' => [
                'title' => "{$n} ".$plural('leader').' never signed in',
                'step' => 'Send them a login link so they can set a password and start.',
                'url' => $tab('leaders'), 'button' => 'Send login links',
            ],
            'no_app' => [
                'title' => "{$n} ".$plural('leader').' not on the app',
                'step' => 'They have signed in before but have no app on their phone. Ask them to install Flock.',
                'url' => $tab('leaders'), 'button' => 'See who',
            ],
            'empty_groups' => [
                'title' => "{$n} empty ".$plural('group'),
                'step' => 'Groups with nobody in them. Add members, or ask the church admin if they are still needed.',
                'url' => $tab('setup'), 'button' => 'See which',
            ],
            'missing_contact' => [
                'title' => "{$n} ".$plural('member').' missing phone or email',
                'step' => 'Not urgent. Add them as you go with Add phone/email.',
                'url' => $tab('setup'), 'button' => 'Add details',
            ],
            default => ['title' => (string) $item['kind'], 'step' => '', 'url' => null, 'button' => null],
        };
    }
}
