<?php

namespace App\Filament\Pages\Oversight;

use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Every church's share of Bacentas that sent, Sunday and midweek, six weeks. Click a church to see its Bacentas. */
class Attendance extends OversightPage
{
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $navigationLabel = 'Attendance';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Attendance';

    protected static ?string $slug = 'oversight/attendance';

    protected static string $view = 'filament.oversight.attendance';

    #[Url(as: 'network')]
    public ?int $network = null;

    /** The church open in the slide-over, if any. */
    #[Url(as: 'church')]
    public ?int $church = null;

    /** Filter inside the slide-over: not_sent | missed */
    public string $list = 'not_sent';

    public function getSubheading(): ?string
    {
        return static::withScopeLabel('Share of Bacentas that sent their attendance, '.self::reportWeekLabel().' and the five weeks before.');
    }

    public function load(): void
    {
        parent::load();

        if ($this->church !== null) {
            $this->openChurch($this->church);
        }
    }

    public function setNetwork(?int $network): void
    {
        $this->network = $network;
    }

    public function setList(string $list): void
    {
        $this->list = $list === 'missed' ? 'missed' : 'not_sent';
    }

    public function openChurch(int $groupId): void
    {
        $this->church = $groupId;
        $this->list = 'not_sent';
        $this->dispatch('open-modal', id: 'oversight-bacentas');
    }

    public function closeChurch(): void
    {
        $this->church = null;
    }

    /** @return array{networks: array, churches: array, weeks: array} */
    public function data(): array
    {
        $all = collect($this->report()->attendance(6));

        $networks = $all->map(fn (array $c) => ['id' => $c['network_id'], 'name' => $c['network']])
            ->unique('id')->sortBy('name')->values();

        if ($this->network !== null && ! $networks->contains('id', $this->network)) {
            $this->network = null;
        }

        $churches = $all
            ->when($this->network !== null, fn (Collection $c) => $c->where('network_id', $this->network))
            ->map(function (array $c) {
                $c['weeks'] = collect($c['weeks'] ?? [])->sortBy('week_start')->values()->all();
                $latest = end($c['weeks']) ?: [];
                $c['sunday_now'] = $latest['sunday_pct'] ?? null;
                $c['midweek_now'] = $latest['midweek_pct'] ?? null;

                return $c;
            })
            // Lowest this week first, so the churches to chase are on top.
            ->sortBy(fn (array $c) => [$c['sunday_now'] ?? -1, $c['name']])
            ->values();

        $weeks = $churches->flatMap(fn ($c) => array_column($c['weeks'], 'week_start'))->unique()->sort()->values()->all();

        return ['networks' => $networks->all(), 'churches' => $churches->all(), 'weeks' => $weeks];
    }

    /** The open church's name and its Bacenta lists. */
    public function panel(): ?array
    {
        if ($this->church === null) {
            return null;
        }

        $row = collect($this->report()->attendance(6))->firstWhere('group_id', $this->church);
        if ($row === null) {
            return null;
        }

        return ['church' => $row, 'd' => $this->report()->churchAttendance($this->church)];
    }

    public static function pctClass(?int $pct): string
    {
        return match (true) {
            $pct === null => 'ov-muted',
            $pct < 70 => 'ov-red-txt',
            $pct < 90 => 'ov-amber-txt',
            default => 'ov-green-txt',
        };
    }
}
