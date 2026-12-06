@php
    $lists = [
        'no_login' => ['No Flock login', 'ov-pill-red', 'Can\'t take attendance at all', true],
        'never_logged_in' => ['Never logged in', 'ov-pill-amber', 'Has a login, never used it', true],
        'no_app' => ['No app', 'ov-pill-gray', 'Not getting reminders', false],
    ];
    $rows = collect($lists)->flatMap(fn ($meta, $key) => collect($d[$key] ?? [])->map(fn ($l) => [...$l, 'problem' => $key]));
    $shown = $this->who === 'all' ? $rows : $rows->where('problem', $this->who);
    $sentWhen = fn ($l) => \App\Filament\Pages\Oversight\OversightPage::sentWhen($l['login_link_sent_at'] ?? null);
    // "Send login links to all": everyone with no login or never logged in who has not had a link today.
    $linkable = $rows->filter(fn ($l) => $lists[$l['problem']][3] && ! ($sentWhen($l)['today'] ?? false))
        ->pluck('leader_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    $broken = (int) ($d['broken_roles'] ?? 0);
    $noLeader = $d['groups_without_leader'] ?? [];
@endphp
<div class="ov-stats">
    @foreach ($lists as $key => [$label, $pill, $note])
        <div class="ov-card ov-stat">
            <div class="ov-stat-label">{{ $label }}</div>
            <div class="ov-stat-value {{ $key === 'no_login' && count($d[$key] ?? []) ? 'ov-red-txt' : '' }}">{{ count($d[$key] ?? []) }}</div>
            <div class="ov-stat-note">{{ $note }}</div>
        </div>
    @endforeach
    <div class="ov-card ov-stat">
        <div class="ov-stat-label">Roles on deleted groups</div>
        <div class="ov-stat-value {{ $broken ? 'ov-red-txt' : '' }}">{{ $broken }}</div>
        <div class="ov-stat-note">@if ($broken)<a class="ov-link" href="{{ \App\Filament\Pages\Oversight\Church::rolesNeedsFixingUrl() }}">Fix in Roles › Needs fixing</a>@else None @endif</div>
    </div>
    <div class="ov-card ov-stat">
        <div class="ov-stat-label">Groups with no leader</div>
        <div class="ov-stat-value">{{ count($noLeader) }}</div>
        <div class="ov-stat-note">{{ collect($noLeader)->pluck('name')->take(2)->implode(', ') ?: 'None' }}</div>
    </div>
</div>

<div class="ov-grid-wide">
    <div class="ov-card">
        <div class="ov-card-head">
            <h3>Leaders to follow up</h3>
            @if (count($linkable) > 1)
                {{ ($this->sendLoginLinkAction)(['leaderIds' => $linkable]) }}
            @endif
            <div class="ov-chips" role="group" aria-label="Show" style="width:100%">
                <button type="button" class="ov-chip" wire:click="setWho('all')" aria-pressed="{{ $this->who === 'all' ? 'true' : 'false' }}">All <b>{{ $rows->count() }}</b></button>
                @foreach ($lists as $key => [$label])
                    <button type="button" class="ov-chip" wire:click="setWho('{{ $key }}')" aria-pressed="{{ $this->who === $key ? 'true' : 'false' }}">{{ $label }} <b>{{ count($d[$key] ?? []) }}</b></button>
                @endforeach
            </div>
        </div>
        @if ($shown->count())
            <div class="ov-table-wrap"><table class="ov-table">
                <thead><tr><th>Leader</th><th>Leads</th><th>Problem</th><th class="ov-right">Fix</th></tr></thead>
                <tbody>
                    @foreach ($shown as $l)
                        <tr wire:key="leader-{{ $l['problem'] }}-{{ $l['leader_id'] }}">
                            <td class="ov-name">{{ $l['name'] }}</td>
                            <td>{{ $l['group'] ?? '–' }}</td>
                            @php $sent = $sentWhen($l); @endphp
                            <td>
                                <span class="ov-pill {{ $lists[$l['problem']][1] }}">{{ $lists[$l['problem']][0] }}</span>
                                @if ($sent && ! $sent['today'])<span class="ov-light-why">Last link {{ $sent['label'] }}</span>@endif
                            </td>
                            <td class="ov-right">
                                @if (! $lists[$l['problem']][3])
                                    {{-- No app: only the leader can install it, so no button. --}}
                                @elseif ($sent['today'] ?? false)
                                    <span class="ov-done">@svg('heroicon-m-check', 'ov-done-icon') Link sent {{ $sent['label'] }}</span>
                                @else
                                    {{ ($this->sendLoginLinkAction)(['leaderId' => $l['leader_id'], 'name' => $l['name']]) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <p class="ov-card-foot" style="border:0">Nobody to follow up here.</p>
        @endif
    </div>

    <div class="ov-stack" style="align-self:start">
        <div class="ov-card">
            <div class="ov-card-head"><h3>Roles on deleted groups <span class="ov-pill {{ $broken ? 'ov-pill-red' : 'ov-pill-gray' }}">{{ $broken }}</span></h3></div>
            <p class="ov-card-foot" style="border:0">
                @if ($broken)
                    These roles point at groups that were deleted. Pick the new group on
                    <a class="ov-link" href="{{ \App\Filament\Pages\Oversight\Church::rolesNeedsFixingUrl() }}">People › Roles › Needs fixing</a>.
                @else
                    No broken roles.
                @endif
            </p>
        </div>
        <div class="ov-card">
            <div class="ov-card-head"><h3>Groups with no leader <span class="ov-pill {{ count($noLeader) ? 'ov-pill-amber' : 'ov-pill-gray' }}">{{ count($noLeader) }}</span></h3></div>
            @if (count($noLeader))
                <dl class="ov-rows">
                    @foreach ($noLeader as $g)
                        <div wire:key="gnl-{{ $g['group_id'] }}"><dd>{{ $g['name'] }}</dd>{{ ($this->assignLeaderAction)(['groupId' => $g['group_id'], 'name' => $g['name']]) }}</div>
                    @endforeach
                </dl>
            @else
                <p class="ov-card-foot" style="border:0">Every group has a leader.</p>
            @endif
        </div>
    </div>
</div>
