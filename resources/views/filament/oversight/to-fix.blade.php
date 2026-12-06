<x-filament-panels::page>
    @include('filament.oversight.partials.styles')

    <div wire:init="load">
    @if (! $ready)
        @include('filament.oversight.partials.loading')
    @else
        @php
            $d = $this->data();
            $churches = $d['churches'] ?? [];
            $done = $d['done'] ?? [];
            $left = collect($churches)->sum(fn ($c) => count($c['items']));
        @endphp
        <div class="ov">
            <div class="ov-card ov-fix-banner">
                <p>
                    @if (count($churches))
                        <b>{{ $left }} {{ \Illuminate\Support\Str::plural('thing', $left) }} to fix in {{ count($churches) }} {{ \Illuminate\Support\Str::plural('church', count($churches)) }}.</b>
                    @else
                        <b>Nothing left to fix.</b>
                    @endif
                    {{ count($done) }} {{ count($done) === 1 ? 'church is' : 'churches are' }} all good{{ ($d['not_started'] ?? 0) ? ', '.$d['not_started'].' not started yet' : '' }}.
                </p>
                <a class="ov-chip" href="{{ \App\Filament\Pages\Oversight\Overview::getUrl() }}">Back to Oversight</a>
            </div>

            @foreach ($churches as $i => $church)
                @php
                    $reds = collect($church['items'])->where('severity', 'red')->count();
                @endphp
                <details class="ov-card ov-fix-church" wire:key="fix-{{ $church['group_id'] }}" @if ($church['worst'] === 'red') open @endif>
                    <summary>
                        <h3>{{ $church['name'] }}</h3>
                        <span class="ov-sub">{{ $church['network'] }}</span>
                        @include('filament.oversight.partials.light', [
                            'state' => $church['worst'],
                            'text' => count($church['items']).' '.\Illuminate\Support\Str::plural('thing', count($church['items'])).' to do'.($reds ? ', '.$reds.' urgent' : ''),
                        ])
                    </summary>
                    <ul class="ov-fix-list">
                        @foreach ($church['items'] as $item)
                            @php $w = \App\Filament\Pages\Oversight\ToFix::describe($item, $church); @endphp
                            <li class="ov-fix-item" wire:key="fix-{{ $church['group_id'] }}-{{ $item['kind'] }}">
                                <div>
                                    @include('filament.oversight.partials.light', ['state' => $item['severity'], 'text' => $w['title']])
                                    <p class="ov-fix-step">{{ $w['step'] }}</p>
                                    @if (! empty($item['roles']))
                                        <ul class="ov-fix-roles">
                                            @foreach ($item['roles'] as $r)
                                                <li><b>{{ $r['leader'] }}</b>, {{ $r['role'] }}: {{ $r['problem'] }}.
                                                    @if ($r['suggest']) Pick <b>{{ $r['suggest'] }}</b>. @else Ask the church which group they lead now. @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @elseif (! empty($item['names']))
                                        <p class="ov-fix-names">{{ collect($item['names'])->take(8)->implode(', ') }}@if (count($item['names']) > 8) and {{ count($item['names']) - 8 }} more @endif</p>
                                    @endif
                                </div>
                                @if ($w['url'])
                                    <a class="ov-fix-go" href="{{ $w['url'] }}">{{ $w['button'] }} <x-filament::icon icon="heroicon-m-arrow-right" /></a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endforeach

            @if (count($done))
                <div class="ov-card ov-fix-banner">
                    <p>@include('filament.oversight.partials.light', ['state' => 'green', 'text' => 'All good: '.collect($done)->pluck('name')->implode(', ')])</p>
                </div>
            @endif
        </div>
    @endif
    </div>
</x-filament-panels::page>
