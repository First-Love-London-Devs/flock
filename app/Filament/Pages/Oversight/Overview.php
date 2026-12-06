<?php

namespace App\Filament\Pages\Oversight;

use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * Every church in reach (the whole zone for Oversight, their own churches for
 * an Overseer), grouped by network, worst first.
 *
 * Three lights per church (setup, leaders, attendance), each with an icon,
 * words and the reasons, so nobody has to read colour alone.
 */
class Overview extends OversightPage
{
    protected static ?string $navigationIcon = 'heroicon-o-eye';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Oversight';

    protected static ?string $slug = 'oversight';

    protected static string $view = 'filament.oversight.overview';

    /** Network id to show, or null for every network. */
    #[Url(as: 'network')]
    public ?int $network = null;

    /** all | red | amber | green | grey (not started) */
    #[Url(as: 'show')]
    public string $show = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    public const RANK = ['red' => 0, 'amber' => 1, 'green' => 2, 'grey' => 3];

    public function getSubheading(): ?string
    {
        return static::scopeLabel();
    }

    public function setNetwork(?int $network): void
    {
        $this->network = $network;
    }

    public function setShow(string $show): void
    {
        $this->show = in_array($show, ['all', 'red', 'amber', 'green', 'grey'], true) ? $show : 'all';
    }

    /**
     * Everything the view needs, worked out once per render.
     *
     * @return array{networks: array, totals: array, counts: array, groups: array, sparks: array, churchCount: int}
     */
    public function data(): array
    {
        $report = $this->report()->overview();
        $networks = collect($report['networks'] ?? [])->sortBy('name')->values();

        if ($this->network !== null && ! $networks->contains('id', $this->network)) {
            $this->network = null;
        }

        $inNetwork = collect($report['churches'] ?? [])
            ->when($this->network !== null, fn (Collection $c) => $c->where('network_id', $this->network));

        $search = mb_strtolower(trim($this->search));
        $searched = $inNetwork->when($search !== '', fn (Collection $c) => $c->filter(
            fn (array $church) => str_contains(mb_strtolower($church['name']), $search)
        ));

        $counts = [
            'all' => $searched->count(),
            'red' => $searched->where('worst', 'red')->count(),
            'amber' => $searched->where('worst', 'amber')->count(),
            'green' => $searched->where('worst', 'green')->count(),
            'grey' => $searched->where('worst', 'grey')->count(),
        ];

        $shown = $searched
            ->when($this->show !== 'all', fn (Collection $c) => $c->where('worst', $this->show))
            ->sortBy(fn (array $church) => [self::RANK[$church['worst']] ?? 3, $church['name']]);

        // One block per network. Networks with a red church come first.
        $groups = $shown->groupBy('network_id')
            ->map(fn (Collection $churches) => [
                'id' => $churches->first()['network_id'],
                'name' => $churches->first()['network'],
                'worst' => $churches->first()['worst'],
                'churches' => $churches->values()->all(),
            ])
            ->sortBy(fn (array $g) => [self::RANK[$g['worst']] ?? 3, $g['name']])
            ->values()
            ->all();

        return [
            'networks' => $networks->all(),
            'totals' => $this->network === null && $search === '' ? $report['totals'] : $this->countTotals($inNetwork),
            'counts' => $counts,
            'groups' => $groups,
            'sparks' => $this->sparks(),
            'churchCount' => $inNetwork->count(),
            'toFixCount' => $this->toFixCount($report['churches'] ?? []),
        ];
    }

    /** Churches across the whole report that still have something to fix (red or amber). */
    private function toFixCount(array $churches): int
    {
        return collect($churches)->whereIn('worst', ['red', 'amber'])->count();
    }

    /** Totals for one network, counted from its churches. Not-started churches are counted apart. */
    private function countTotals(Collection $churches): array
    {
        $notStarted = $churches->where('worst', 'grey')->count();
        $churches = $churches->where('worst', '!=', 'grey');

        $light = fn (string $key) => [
            'red' => $churches->where("{$key}.state", 'red')->count(),
            'amber' => $churches->where("{$key}.state", 'amber')->count(),
            'green' => $churches->where("{$key}.state", 'green')->count(),
        ];

        return [
            'churches' => $churches->count(),
            'not_started' => $notStarted,
            'setup' => $light('setup'),
            'leaders' => $light('leaders'),
            'attendance' => $light('attendance'),
        ];
    }

    /** group id => six Sunday percentages, oldest first, for the little bars. */
    private function sparks(): array
    {
        return collect($this->report()->attendance(6))
            ->mapWithKeys(fn (array $church) => [
                $church['group_id'] => collect($church['weeks'] ?? [])->sortBy('week_start')->pluck('sunday_pct')->all(),
            ])
            ->all();
    }
}
