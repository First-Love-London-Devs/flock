<x-filament-panels::page>
    @include('filament.oversight.partials.styles')

    <div wire:init="load">
    @if (! $ready)
        @include('filament.oversight.partials.loading')
    @else
        @php $d = $this->data(); @endphp
        <div class="ov">
            @if (! count($d['churches']) && $this->network === null)
                @include('filament.oversight.partials.empty')
            @else
                <div class="ov-chips" role="group" aria-label="Network">
                    <button type="button" class="ov-chip" wire:click="setNetwork(null)" aria-pressed="{{ $this->network === null ? 'true' : 'false' }}">All networks</button>
                    @foreach ($d['networks'] as $n)
                        <button type="button" class="ov-chip" wire:click="setNetwork({{ (int) $n['id'] }})" aria-pressed="{{ $this->network === (int) $n['id'] ? 'true' : 'false' }}">{{ $n['name'] }}</button>
                    @endforeach
                </div>

                <div class="ov-card">
                    <div class="ov-table-wrap"><table class="ov-table">
                        <thead>
                            <tr>
                                <th>Church</th>
                                <th>Network</th>
                                <th>Sunday</th>
                                <th>Midweek</th>
                                @foreach ($d['weeks'] as $w)<th class="ov-num" title="Week starting Monday {{ \Carbon\Carbon::parse($w)->format('j M') }}">{{ \Carbon\Carbon::parse($w)->format('j M') }}</th>@endforeach
                                <th><span class="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($d['churches'] as $c)
                                <tr class="ov-click" wire:key="att-{{ $c['group_id'] }}" wire:click="openChurch({{ (int) $c['group_id'] }})">
                                    <td class="ov-name"><button type="button" wire:click.stop="openChurch({{ (int) $c['group_id'] }})">{{ $c['name'] }}</button></td>
                                    <td class="ov-muted">{{ $c['network'] }}</td>
                                    <td class="ov-num {{ \App\Filament\Pages\Oversight\Attendance::pctClass($c['sunday_now']) }}" style="font-weight:600">{{ $c['sunday_now'] !== null ? $c['sunday_now'].'%' : '–' }}</td>
                                    <td class="ov-num {{ \App\Filament\Pages\Oversight\Attendance::pctClass($c['midweek_now']) }}" style="font-weight:600">{{ $c['midweek_now'] !== null ? $c['midweek_now'].'%' : '–' }}</td>
                                    @foreach ($d['weeks'] as $w)
                                        @php $wk = collect($c['weeks'])->firstWhere('week_start', $w); @endphp
                                        <td class="ov-num ov-muted">{{ isset($wk['sunday_pct']) ? $wk['sunday_pct'].'%' : '–' }}<br><span style="font-size:.75rem">{{ isset($wk['midweek_pct']) ? $wk['midweek_pct'].'%' : '–' }}</span></td>
                                    @endforeach
                                    <td class="ov-right ov-muted"><x-filament::icon icon="heroicon-m-chevron-right" style="width:1rem;height:1rem;display:inline" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table></div>
                    <div class="ov-card-foot">Each week shows Sunday on top and midweek below. Red under 70%, amber 70 to 89%, green 90% and up.</div>
                </div>
            @endif
        </div>
    @endif
    </div>

    <x-filament::modal id="oversight-bacentas" slide-over width="3xl" x-on:modal-closed.window="if ($event.detail.id === 'oversight-bacentas') $wire.closeChurch()">
        @php $p = $ready ? $this->panel() : null; @endphp
        @if ($p)
            <x-slot name="heading">{{ $p['church']['name'] }}</x-slot>
            <x-slot name="description">{{ $p['church']['network'] }} · Bacentas that haven't sent</x-slot>
            <div class="ov">
                @include('filament.oversight.partials.bacentas', ['d' => $p['d']])
                <a class="ov-link" style="font-size:.875rem" href="{{ \App\Filament\Pages\Oversight\Church::getUrl(['church' => $p['church']['group_id'], 'tab' => 'setup']) }}">Open {{ $p['church']['name'] }} setup</a>
            </div>
        @else
            <x-slot name="heading">Loading…</x-slot>
            <div class="ov-skel" style="height:12rem"></div>
        @endif
    </x-filament::modal>
</x-filament-panels::page>
