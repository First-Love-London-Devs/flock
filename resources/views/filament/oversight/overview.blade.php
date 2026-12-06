<x-filament-panels::page>
    @include('filament.oversight.partials.styles')

    <div wire:init="load">
    @if (! $ready)
        @include('filament.oversight.partials.loading')
    @else
        @php
            $d = $this->data();
            $t = $d['totals'];
            $total = max(0, (int) ($t['churches'] ?? 0));
            $notStarted = (int) ($t['not_started'] ?? 0);
            $pct = fn (int $n) => $total ? round($n / $total * 100) : 0;
            $cards = [
                'setup' => ['Churches fully set up', 'set up'],
                'leaders' => ['Leaders all on Flock', 'all good'],
                'attendance' => ['Attendance coming in', '90% or more sent'],
            ];
        @endphp

        <div class="ov">
            <div class="ov-toolbar">
                <p class="ov-sub">
                    {{ $total }} {{ \Illuminate\Support\Str::plural('church', $total) }}@if ($notStarted) (plus {{ $notStarted }} not started yet)@endif
                    @if ($this->network !== null) in {{ collect($d['networks'])->firstWhere('id', $this->network)['name'] ?? 'this network' }} @else across every network @endif
                    · {{ \App\Filament\Pages\Oversight\OversightPage::reportWeekLabel() }}
                </p>
                @include('filament.oversight.partials.legend')
            </div>

            @if (! count($d['networks']) && ! $d['churchCount'])
                @include('filament.oversight.partials.empty')
            @else
                @if ($d['toFixCount'])
                    <div class="ov-card ov-fix-banner">
                        <p><b>{{ $d['toFixCount'] }} {{ $d['toFixCount'] === 1 ? 'church has' : 'churches have' }} something to fix.</b> See exactly what, and fix it from one list.</p>
                        <a class="ov-fix-go" href="{{ \App\Filament\Pages\Oversight\ToFix::getUrl() }}">Open the to-fix list <x-filament::icon icon="heroicon-m-arrow-right" /></a>
                    </div>
                @endif

                <div class="ov-stats">
                    <div class="ov-card ov-stat">
                        <div class="ov-stat-label">Churches</div>
                        <div class="ov-stat-value">{{ $total }}</div>
                        <div class="ov-stat-note">{{ count($d['networks']) }} {{ \Illuminate\Support\Str::plural('network', count($d['networks'])) }}@if ($notStarted) · {{ $notStarted }} not started @endif</div>
                    </div>
                    @foreach ($cards as $key => [$label, $greenWords])
                        @php $l = $t[$key] ?? ['red' => 0, 'amber' => 0, 'green' => 0]; @endphp
                        <div class="ov-card ov-stat">
                            <div class="ov-stat-label">{{ $label }}</div>
                            <div class="ov-stat-value">{{ $l['green'] }}<small>of {{ $total }}</small></div>
                            <div class="ov-bar" role="img" aria-label="{{ $l['green'] }} all good, {{ $l['amber'] }} need a look, {{ $l['red'] }} need fixing">
                                <span style="width:{{ $pct($l['green']) }}%;background:rgb(var(--success-500))"></span>
                                <span style="width:{{ $pct($l['amber']) }}%;background:rgb(var(--warning-400))"></span>
                                <span style="width:{{ $pct($l['red']) }}%;background:rgb(var(--danger-500))"></span>
                            </div>
                            <div class="ov-stat-note">{{ $l['red'] }} need fixing · {{ $l['amber'] }} need a look</div>
                        </div>
                    @endforeach
                </div>

                <div class="ov-toolbar">
                    <div class="ov-chips" role="group" aria-label="Network">
                        <button type="button" class="ov-chip" wire:click="setNetwork(null)" aria-pressed="{{ $this->network === null ? 'true' : 'false' }}">All networks</button>
                        @foreach ($d['networks'] as $n)
                            <button type="button" class="ov-chip" wire:click="setNetwork({{ (int) $n['id'] }})" aria-pressed="{{ $this->network === (int) $n['id'] ? 'true' : 'false' }}">{{ $n['name'] }} @isset($n['churches'])<b>{{ (int) $n['churches'] }}</b>@endisset</button>
                        @endforeach
                    </div>
                    <div class="ov-search">
                        <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                            <x-filament::input type="search" wire:model.live.debounce.300ms="search" placeholder="Search churches" maxlength="100" aria-label="Search churches" />
                        </x-filament::input.wrapper>
                    </div>
                </div>

                <div class="ov-chips" role="group" aria-label="Show">
                    @foreach (['all' => 'All', 'red' => 'Needs fixing', 'amber' => 'Needs a look', 'green' => 'All good', 'grey' => 'Not started'] as $key => $label)
                        <button type="button" class="ov-chip" wire:click="setShow('{{ $key }}')" aria-pressed="{{ $this->show === $key ? 'true' : 'false' }}">{{ $label }} <b>{{ $d['counts'][$key] }}</b></button>
                    @endforeach
                </div>

                @forelse ($d['groups'] as $group)
                    @php
                        // The network's own counts come from the report, so they cover all its churches even when a filter hides some.
                        $net = collect($d['networks'])->firstWhere('id', $group['id']) ?? [];
                        $netChurches = (int) ($net['churches'] ?? count($group['churches']));
                        $netRed = (int) ($net['red'] ?? 0);
                        $netAmber = (int) ($net['amber'] ?? 0);
                        $netGrey = (int) ($net['grey'] ?? 0);
                    @endphp
                    <div class="ov-card" wire:key="network-{{ $group['id'] }}" x-data="{ open: true }">
                        <button type="button" class="ov-network-head" x-on:click="open = ! open" x-bind:aria-expanded="open ? 'true' : 'false'" aria-expanded="true" aria-controls="ov-net-{{ $group['id'] }}">
                            {{ $group['name'] }}
                            <span class="ov-net-stat">{{ $netChurches }} {{ \Illuminate\Support\Str::plural('church', $netChurches) }}</span>
                            <span class="ov-net-stat {{ $netRed ? 'ov-red-txt' : '' }}">{{ $netRed }} need fixing</span>
                            <span class="ov-net-stat">{{ $netAmber }} {{ $netAmber === 1 ? 'needs' : 'need' }} a look</span>
                            @if ($netGrey)<span class="ov-net-stat">{{ $netGrey }} not started</span>@endif
                            <span class="ov-net-stat">Sunday <b>{{ isset($net['sunday_pct']) ? $net['sunday_pct'].'%' : '–' }}</b></span>
                            <span class="ov-net-stat">Midweek <b>{{ isset($net['midweek_pct']) ? $net['midweek_pct'].'%' : '–' }}</b></span>
                            <x-filament::icon icon="heroicon-m-chevron-down" class="ov-net-chev" />
                        </button>
                        <div class="ov-table-wrap" id="ov-net-{{ $group['id'] }}" x-show="open">
                            <table class="ov-table" style="table-layout:fixed;min-width:60rem">
                                <thead>
                                    <tr>
                                        <th style="width:15%">Church</th>
                                        <th style="width:21%">Setup</th>
                                        <th style="width:21%">Leaders</th>
                                        <th style="width:17%">Attendance this week</th>
                                        <th style="width:8%">Sunday</th>
                                        <th style="width:8%">Midweek</th>
                                        <th style="width:10%">Last 6 Sundays</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($group['churches'] as $church)
                                        @php
                                            $url = \App\Filament\Pages\Oversight\Church::getUrl(['church' => $church['group_id']]);
                                            $spark = $d['sparks'][$church['group_id']] ?? [];
                                        @endphp
                                        <tr @class(['ov-click', 'ov-not-started' => $church['worst'] === 'grey']) wire:key="church-{{ $church['group_id'] }}" onclick="if (! event.target.closest('a,button')) window.location = '{{ $url }}'">
                                            <td><a class="ov-name" href="{{ $url }}">{{ $church['name'] }}</a></td>
                                            <td>@include('filament.oversight.partials.lightcell', ['light' => $church['setup'], 'fallback' => null])</td>
                                            <td>@include('filament.oversight.partials.lightcell', ['light' => $church['leaders'], 'fallback' => null])</td>
                                            <td>@include('filament.oversight.partials.lightcell', ['light' => $church['attendance'], 'fallback' => null])</td>
                                            <td class="ov-num">{{ isset($church['attendance']['sunday_pct']) ? $church['attendance']['sunday_pct'].'%' : '–' }}</td>
                                            <td class="ov-num">{{ isset($church['attendance']['midweek_pct']) ? $church['attendance']['midweek_pct'].'%' : '–' }}</td>
                                            <td>
                                                <span class="ov-spark" role="img" aria-label="Sunday attendance sent, last six weeks: {{ collect($spark)->map(fn ($p) => $p === null ? 'none' : $p.'%')->implode(', ') }}">
                                                    @foreach ($spark as $p)
                                                        <span @class(['ov-none' => $p === null]) style="height:{{ $p === null ? 2 : max(3, round($p / 100 * 24)) }}px"></span>
                                                    @endforeach
                                                </span>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    @include('filament.oversight.partials.empty', [
                        'title' => 'No churches match',
                        'body' => 'Try another network, or clear the search.',
                    ])
                @endforelse
            @endif
        </div>
    @endif
    </div>
</x-filament-panels::page>
