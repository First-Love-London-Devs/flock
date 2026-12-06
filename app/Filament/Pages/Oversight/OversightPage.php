<?php

namespace App\Filament\Pages\Oversight;

use App\Models\User;
use App\Support\Oversight\LeaderOptions;
use App\Support\Oversight\ScheduleForm;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Shared ground for the Oversight pages, used by both oversight roles: the
 * Oversight role sees every church in the tenant, an Overseer (a bishop) only
 * the churches under their scope group.
 *
 * Every page reads through OversightReport and every fix goes through
 * OversightActions, both resolved from the container by name so the pages
 * never touch the tables themselves. The pages only appear for someone the
 * 'oversee' gate lets in; with no gate defined nobody sees them.
 *
 * Nothing here deletes, restores or edits attendance numbers. The only
 * buttons are the five fixes either role is allowed to make (OversightActions
 * also refuses an Overseer anything outside their churches).
 */
abstract class OversightPage extends Page
{
    public const REPORT = 'App\\Services\\Oversight\\OversightReport';

    public const ACTIONS = 'App\\Services\\Oversight\\OversightActions';

    protected static ?string $navigationGroup = 'Oversight';

    /** False until the page has asked for its data, so it can show a loading state first. */
    #[Locked]
    public bool $ready = false;

    public static function canAccess(): bool
    {
        return Gate::allows('oversee');
    }

    public function load(): void
    {
        $this->ready = true;
    }

    /**
     * The report week, Monday to Sunday: the week holding the most recent
     * Sunday on or before today (the same week OversightReport uses).
     */
    public static function reportWeekLabel(): string
    {
        $sunday = now()->isSunday() ? now()->startOfDay() : now()->previous(Carbon::SUNDAY);
        $monday = $sunday->copy()->subDays(6);

        return 'week of Monday '.$monday->format('j M').' to Sunday '.$sunday->format('j M');
    }

    /** The church's own timezone, the one the once-a-day limits are counted in. */
    public static function timezone(): string
    {
        return (function_exists('tenant') ? tenant()?->getTimezone() : null) ?? config('church.timezone', 'Europe/London');
    }

    /**
     * When a link or reminder went, for the row that shows it: "09:40" if it
     * was today (so the button is gone until tomorrow), "3 Dec" if earlier,
     * null if never.
     *
     * @return array{today: bool, label: string}|null
     */
    public static function sentWhen(?string $iso): ?array
    {
        if (blank($iso)) {
            return null;
        }

        try {
            $at = Carbon::parse($iso)->setTimezone(self::timezone());
        } catch (\Throwable) {
            return null;
        }

        $today = $at->isSameDay(now(self::timezone()));

        return ['today' => $today, 'label' => $today ? $at->format('H:i') : $at->format('j M')];
    }

    /** The report, confined to the signed-in login's churches (whole tenant for Oversight). */
    protected function report(): object
    {
        return app(self::REPORT)->scopedTo(User::currentOversightScopeIds());
    }

    /**
     * For an Overseer, the line under the page heading naming their churches,
     * e.g. "Your churches: Germany". Null for everyone else.
     */
    public static function scopeLabel(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User || ! $user->isOverseer()) {
            return null;
        }

        return 'Your churches: '.($user->scopeGroup?->name ?? 'none set');
    }

    /** Puts scopeLabel() in front of a page's own subheading. */
    protected static function withScopeLabel(?string $subheading): ?string
    {
        $scope = static::scopeLabel();

        return $scope === null ? $subheading : trim($scope.'. '.($subheading ?? ''));
    }

    protected function fixes(): object
    {
        return app(self::ACTIONS);
    }

    /**
     * Run one fix and say how it went in a toast.
     *
     * The message is whatever the action returns. A refusal or a validation
     * problem shows as a red toast and keeps the modal open.
     */
    protected function runFix(Action $action, callable $fix): void
    {
        try {
            $message = $fix($this->fixes());
        } catch (AuthorizationException) {
            Notification::make()->danger()->title('You are not allowed to make that change.')->send();
            $action->halt();

            return;
        } catch (ValidationException $e) {
            Notification::make()->danger()->title(collect($e->errors())->flatten()->first() ?: 'That did not look right.')->send();
            $action->halt();

            return;
        }

        Notification::make()->success()->title(is_string($message) && $message !== '' ? $message : 'Done.')->send();
    }

    // ── The fixes, as page actions. Blade renders them with arguments. ──

    public function assignLeaderAction(): Action
    {
        return Action::make('assignLeader')
            ->label('Assign leader')
            ->icon('heroicon-m-user-plus')
            ->size('sm')
            ->color('gray')
            ->modalHeading(fn (array $arguments) => 'Assign a leader to '.($arguments['name'] ?? 'this Bacenta'))
            ->modalDescription('They become the leader of this group. The change is logged with your name.')
            ->modalSubmitActionLabel('Assign leader')
            ->form([
                Forms\Components\Select::make('leader_id')
                    ->label('Leader')
                    ->placeholder('Search by name')
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search) => LeaderOptions::search($search))
                    ->getOptionLabelUsing(fn ($value) => LeaderOptions::label((int) $value))
                    ->required(),
                Forms\Components\Checkbox::make('send_login_link')
                    ->label('Send them a login link by email')
                    ->helperText('They set their own password. At most one link a day.')
                    ->default(true),
            ])
            ->action(fn (Action $action, array $arguments, array $data) => $this->runFix(
                $action,
                fn ($fixes) => $fixes->assignGroupLeader(
                    (int) $arguments['groupId'],
                    (int) $data['leader_id'],
                    (bool) ($data['send_login_link'] ?? false),
                ),
            ));
    }

    public function setScheduleAction(): Action
    {
        return Action::make('setSchedule')
            ->label('Set schedule')
            ->icon('heroicon-m-clock')
            ->size('sm')
            ->color('gray')
            ->modalHeading(fn (array $arguments) => 'Set the attendance times for '.($arguments['name'] ?? 'this church'))
            ->modalDescription('These replace the church\'s current attendance times, so add every service. Leaders are reminded in each window. The change is logged with your name.')
            ->modalSubmitActionLabel('Save schedule')
            ->form(ScheduleForm::fields())
            ->action(fn (Action $action, array $arguments, array $data) => $this->runFix(
                $action,
                fn ($fixes) => $fixes->updateSchedule((int) $arguments['groupId'], ScheduleForm::toSchedule($data)),
            ));
    }

    public function addContactAction(): Action
    {
        return Action::make('addContact')
            ->label(fn (array $arguments) => match ($arguments['missing'] ?? ['phone', 'email']) {
                ['phone'] => 'Add phone',
                ['email'] => 'Add email',
                default => 'Add phone/email',
            })
            ->icon('heroicon-m-phone')
            ->size('sm')
            ->color('gray')
            ->modalHeading(fn (array $arguments) => 'Add contact details for '.($arguments['name'] ?? 'this member'))
            ->modalDescription('Only fill in what is missing. The change is logged with your name.')
            ->modalSubmitActionLabel('Save')
            ->form(fn (array $arguments) => [
                Forms\Components\TextInput::make('phone')
                    ->label('Phone')
                    ->tel()
                    ->maxLength(30)
                    ->requiredWithout('email')
                    ->validationMessages(['required_without' => 'Fill in a phone number or an email.'])
                    ->visible(in_array('phone', $arguments['missing'] ?? ['phone', 'email'], true)),
                Forms\Components\TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->maxLength(255)
                    ->requiredWithout('phone')
                    ->validationMessages(['required_without' => 'Fill in a phone number or an email.'])
                    ->visible(in_array('email', $arguments['missing'] ?? ['phone', 'email'], true)),
            ])
            ->action(fn (Action $action, array $arguments, array $data) => $this->runFix(
                $action,
                fn ($fixes) => $fixes->updateMemberContact(
                    (int) $arguments['memberId'],
                    filled($data['phone'] ?? null) ? trim($data['phone']) : null,
                    filled($data['email'] ?? null) ? trim($data['email']) : null,
                ),
            ));
    }

    /**
     * One leader (leaderId) or several at once (leaderIds, for "Send login
     * links to all"). The action itself keeps it to one link per leader a day.
     */
    public function sendLoginLinkAction(): Action
    {
        $many = fn (array $arguments) => isset($arguments['leaderIds']);
        $count = fn (array $arguments) => count($arguments['leaderIds'] ?? []);

        return Action::make('sendLoginLink')
            ->label(fn (array $arguments) => $many($arguments) ? 'Send login links to all '.$count($arguments) : 'Send login link')
            ->icon('heroicon-m-paper-airplane')
            ->size('sm')
            ->color(fn (array $arguments) => $many($arguments) ? 'primary' : 'gray')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-paper-airplane')
            ->modalHeading(fn (array $arguments) => $many($arguments)
                ? 'Send login links to '.$count($arguments).' leaders?'
                : 'Send '.($arguments['name'] ?? 'this leader').' a login link?')
            ->modalDescription(fn (array $arguments) => ($many($arguments)
                ? 'Each of them gets an email with a link to set their own password. '
                : 'They get an email with a link to set their own password. ')
                .'If they have no Flock login yet, one is made for them first. Nobody sees the password, and nobody gets more than one link a day.')
            ->modalSubmitActionLabel(fn (array $arguments) => $many($arguments) ? 'Send links' : 'Send link')
            ->action(fn (Action $action, array $arguments) => $this->runFix(
                $action,
                fn ($fixes) => $fixes->sendLoginLink($many($arguments)
                    ? array_values(array_unique(array_map('intval', $arguments['leaderIds'])))
                    : (int) $arguments['leaderId']),
            ));
    }

    public function remindAction(): Action
    {
        return Action::make('remind')
            ->label(fn (array $arguments) => count($arguments['groupIds'] ?? []) > 1 ? 'Remind all not sent ('.count($arguments['groupIds']).')' : 'Remind')
            ->icon('heroicon-m-bell-alert')
            ->size('sm')
            ->color(fn (array $arguments) => count($arguments['groupIds'] ?? []) > 1 ? 'primary' : 'gray')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-bell-alert')
            ->modalHeading(fn (array $arguments) => count($arguments['groupIds'] ?? []) > 1
                ? 'Remind '.count($arguments['groupIds']).' Bacenta leaders?'
                : 'Remind the leader of '.($arguments['name'] ?? 'this Bacenta').'?')
            ->modalDescription('They get a push reminder to send this week\'s attendance. Each Bacenta is reminded at most once a day.')
            ->modalSubmitActionLabel('Send reminder')
            ->action(fn (Action $action, array $arguments) => $this->runFix(
                $action,
                function ($fixes) use ($arguments) {
                    $result = $fixes->remindNotSent(array_map('intval', $arguments['groupIds'] ?? []));

                    if (! is_int($result)) {
                        return $result;
                    }

                    return match ($result) {
                        0 => 'No reminders sent. They were already reminded today.',
                        1 => 'Reminder sent to 1 leader.',
                        default => "Reminder sent to {$result} leaders.",
                    };
                },
            ));
    }
}
