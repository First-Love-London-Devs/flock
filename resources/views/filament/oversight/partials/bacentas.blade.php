{{-- A church's Bacentas: who hasn't sent this week, who has missed two or more in a row. Used on the Church tab and the Attendance slide-over. --}}
@php
    $notSent = $d['not_sent_this_week'] ?? [];
    $missed = $d['missed_two_plus'] ?? [];
    $sentWhen = fn ($b) => \App\Filament\Pages\Oversight\OversightPage::sentWhen($b['reminded_at'] ?? null);
    // "Remind all not sent": Bacentas with a leader that have not been reminded today.
    $remindable = collect($notSent)
        ->filter(fn ($b) => ($b['leader_id'] ?? null) && ! ($sentWhen($b)['today'] ?? false))
        ->pluck('group_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
@endphp
<div class="ov-card">
    <div class="ov-card-head">
        <div class="ov-chips" role="group" aria-label="Show">
            <button type="button" class="ov-chip" wire:click="setList('not_sent')" aria-pressed="{{ $this->list === 'not_sent' ? 'true' : 'false' }}">Not sent this week <b>{{ count($notSent) }}</b></button>
            <button type="button" class="ov-chip" wire:click="setList('missed')" aria-pressed="{{ $this->list === 'missed' ? 'true' : 'false' }}">Missed 2+ in a row <b>{{ count($missed) }}</b></button>
        </div>
        @if ($this->list === 'not_sent' && count($remindable) > 1)
            {{ ($this->remindAction)(['groupIds' => $remindable]) }}
        @endif
    </div>

    @if ($this->list === 'not_sent')
        @if (count($notSent))
            <div class="ov-table-wrap"><table class="ov-table">
                <thead><tr><th>Bacenta</th><th>Leader</th><th>Service</th><th class="ov-right">Fix</th></tr></thead>
                <tbody>
                    @foreach ($notSent as $b)
                        @php $sent = $sentWhen($b); @endphp
                        <tr wire:key="ns-{{ $b['group_id'] }}-{{ $b['service'] }}">
                            <td class="ov-name">{{ $b['name'] }}</td>
                            <td>
                                @if ($b['leader_name'] ?? null){{ $b['leader_name'] }}@else<span class="ov-red-txt" style="font-weight:600">No leader</span>@endif
                                @if ($sent && ! $sent['today'] && ($b['leader_id'] ?? null))<span class="ov-light-why">Last reminded {{ $sent['label'] }}</span>@endif
                            </td>
                            <td>{{ ($b['service'] ?? '') === 'midweek' ? 'Midweek' : 'Sunday' }}</td>
                            <td class="ov-right">
                                @if (! ($b['leader_id'] ?? null))
                                    {{ ($this->assignLeaderAction)(['groupId' => $b['group_id'], 'name' => $b['name']]) }}
                                @elseif ($sent['today'] ?? false)
                                    <span class="ov-done">@svg('heroicon-m-check', 'ov-done-icon') Reminded {{ $sent['label'] }}</span>
                                @else
                                    {{ ($this->remindAction)(['groupIds' => [$b['group_id']], 'name' => $b['name']]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <div class="ov-empty"><h3>Everyone has sent this week</h3><p>Every Bacenta has sent its attendance.</p></div>
        @endif
    @else
        @if (count($missed))
            <div class="ov-table-wrap"><table class="ov-table">
                <thead><tr><th>Bacenta</th><th>Leader</th><th>Last 6 weeks</th><th>In a row</th></tr></thead>
                <tbody>
                    @foreach ($missed as $b)
                        <tr wire:key="m-{{ $b['group_id'] }}">
                            <td class="ov-name">{{ $b['name'] }}</td>
                            <td>@if ($b['leader_name'] ?? null){{ $b['leader_name'] }}@else<span class="ov-red-txt" style="font-weight:600">No leader</span>@endif</td>
                            <td>
                                @php $dots = $b['dots'] ?? []; @endphp
                                <span class="ov-dots" role="img" aria-label="Oldest first: {{ implode(', ', array_map(fn ($x) => $x === 'none' ? 'no service' : $x, $dots)) }}">
                                    @foreach ($dots as $dot)
                                        <span class="ov-dot ov-dot-{{ in_array($dot, ['sent', 'missed', 'none'], true) ? $dot : 'none' }}"></span>
                                    @endforeach
                                </span>
                            </td>
                            <td><span class="ov-pill {{ ($b['weeks_missed'] ?? 0) >= 2 ? 'ov-pill-red' : 'ov-pill-gray' }}">{{ $b['weeks_missed'] }} {{ \Illuminate\Support\Str::plural('week', (int) $b['weeks_missed']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <div class="ov-empty"><h3>Nobody has missed two weeks in a row</h3></div>
        @endif
    @endif

    <div class="ov-card-foot" style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap">
        <span class="ov-dots"><span class="ov-dot ov-dot-sent"></span> Sent &nbsp; <span class="ov-dot ov-dot-missed"></span> Not sent &nbsp; <span class="ov-dot ov-dot-none"></span> No service</span>
        <span>Oldest on the left, this week on the right</span>
    </div>
</div>
