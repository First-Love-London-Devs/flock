<?php

namespace App\Filament\Pages\Oversight;

use App\Filament\Resources\LeaderRoleResource;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/** One church: Setup, Leaders and Attendance tabs, each with its fixes. */
class Church extends OversightPage
{
    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'oversight/church';

    protected static string $view = 'filament.oversight.church';

    #[Locked]
    #[Url(as: 'church')]
    public ?int $church = null;

    /** setup | leaders | attendance */
    #[Url(as: 'tab')]
    public string $tab = 'setup';

    /** Filter on the Leaders tab: all | no_login | never_logged_in | no_app */
    public string $who = 'all';

    /** Filter on the Attendance tab: not_sent | missed */
    public string $list = 'not_sent';

    public const TABS = ['setup' => 'Setup', 'leaders' => 'Leaders', 'attendance' => 'Attendance'];

    public function mount(): void
    {
        abort_unless($this->church !== null && $this->church > 0, 404);
        $this->tab = isset(self::TABS[$this->tab]) ? $this->tab : 'setup';
    }

    public function setTab(string $tab): void
    {
        $this->tab = isset(self::TABS[$tab]) ? $tab : 'setup';
    }

    public function setWho(string $who): void
    {
        $this->who = in_array($who, ['all', 'no_login', 'never_logged_in', 'no_app'], true) ? $who : 'all';
    }

    public function setList(string $list): void
    {
        $this->list = $list === 'missed' ? 'missed' : 'not_sent';
    }

    /** This church's row from the overview: name, network and the three lights. */
    public function summary(): array
    {
        return $this->summary ??= collect($this->report()->overview()['churches'] ?? [])
            ->firstWhere('group_id', $this->church)
            ?? abort(404);
    }

    /** Kept for one request only; Livewire does not carry protected properties over. */
    protected ?array $summary = null;

    public function getTitle(): string|Htmlable
    {
        return $this->ready ? $this->summary()['name'] : 'Church';
    }

    public function getSubheading(): ?string
    {
        return static::scopeLabel();
    }

    public function getBreadcrumbs(): array
    {
        return [
            Overview::getUrl() => 'Oversight',
            ...($this->ready ? [$this->summary()['name']] : []),
        ];
    }

    public function tabData(): array
    {
        return match ($this->tab) {
            'leaders' => $this->report()->churchLeaders($this->church),
            'attendance' => $this->report()->churchAttendance($this->church),
            default => $this->report()->churchSetup($this->church),
        };
    }

    public static function rolesNeedsFixingUrl(): string
    {
        return LeaderRoleResource::getUrl('index', ['activeTab' => 'fix']);
    }
}
