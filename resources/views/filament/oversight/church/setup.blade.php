@php
    $missing = $d['members_missing_contact'] ?? [];
    $noLeader = $d['bacentas_without_leader'] ?? [];
    $empty = $d['empty_groups'] ?? [];
    $tick = fn (bool $ok, string $bad = 'Missing') => view('filament.oversight.partials.light', ['state' => $ok ? 'green' : 'red', 'text' => $ok ? 'In place' : $bad]);
    $basicsOk = ($d['pastor'] ?? null) && ($d['admin'] ?? null) && ($d['schedule_set'] ?? false);
@endphp
<div class="ov-grid-2">
    <div class="ov-stack">
        <div class="ov-card">
            <div class="ov-card-head">
                <h3>The basics</h3>
                @include('filament.oversight.partials.light', ['state' => $basicsOk ? 'green' : 'red', 'text' => $basicsOk ? 'All in place' : 'Needs fixing'])
            </div>
            <dl class="ov-rows">
                <div><dt>Pastor</dt><dd>{{ $d['pastor']['name'] ?? 'No pastor yet' }}</dd>{!! $tick((bool) ($d['pastor'] ?? null), 'No pastor') !!}</div>
                <div><dt>Church admin</dt><dd>{{ $d['admin']['name'] ?? 'No admin yet' }}</dd>{!! $tick((bool) ($d['admin'] ?? null), 'No admin') !!}</div>
                <div>
                    <dt>Attendance schedule</dt>
                    <dd>{{ ($d['schedule_set'] ?? false) ? 'Set' : 'Not set' }}</dd>
                    {{ ($this->setScheduleAction)(['groupId' => $this->church, 'name' => $c['name']]) }}
                    {!! $tick((bool) ($d['schedule_set'] ?? false), 'No schedule') !!}
                </div>
                <div><dt>Bacentas</dt><dd>{{ (int) ($d['bacenta_count'] ?? 0) }}</dd>{!! $tick(($d['bacenta_count'] ?? 0) > 0, 'None yet') !!}</div>
            </dl>
        </div>

        <div class="ov-card">
            <div class="ov-card-head">
                <h3>Bacentas with no leader <span class="ov-pill {{ count($noLeader) ? 'ov-pill-amber' : 'ov-pill-gray' }}">{{ count($noLeader) }}</span></h3>
            </div>
            @if (count($noLeader))
                <div class="ov-table-wrap"><table class="ov-table">
                    <thead><tr><th>Bacenta</th><th class="ov-right">Fix</th></tr></thead>
                    <tbody>
                        @foreach ($noLeader as $g)
                            <tr wire:key="noleader-{{ $g['group_id'] }}">
                                <td class="ov-name">{{ $g['name'] }}</td>
                                <td class="ov-right">{{ ($this->assignLeaderAction)(['groupId' => $g['group_id'], 'name' => $g['name']]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @else
                <p class="ov-card-foot" style="border:0">Every Bacenta has a leader.</p>
            @endif
        </div>

        <div class="ov-card">
            <div class="ov-card-head">
                <h3>Empty groups <span class="ov-pill {{ count($empty) ? 'ov-pill-amber' : 'ov-pill-gray' }}">{{ count($empty) }}</span></h3>
                <span class="ov-sub">Groups with nobody in them</span>
            </div>
            @if (count($empty))
                <dl class="ov-rows">
                    @foreach ($empty as $g)<div wire:key="empty-{{ $g['group_id'] }}"><dd>{{ $g['name'] }}</dd><span class="ov-sub">no members</span></div>@endforeach
                </dl>
            @else
                <p class="ov-card-foot" style="border:0">No empty groups.</p>
            @endif
        </div>
    </div>

    <div class="ov-card" style="align-self:start">
        <div class="ov-card-head">
            <h3>Members missing a phone or email <span class="ov-pill {{ count($missing) ? 'ov-pill-amber' : 'ov-pill-gray' }}">{{ count($missing) }}</span></h3>
            <span class="ov-sub">Needs a look only, never makes a church red</span>
        </div>
        @if (count($missing))
            <div class="ov-table-wrap"><table class="ov-table">
                <thead><tr><th>Member</th><th>Missing</th><th class="ov-right">Fix</th></tr></thead>
                <tbody>
                    @foreach ($missing as $m)
                        @php $both = count($m['missing'] ?? []) > 1; @endphp
                        <tr wire:key="contact-{{ $m['member_id'] }}">
                            <td class="ov-name">{{ $m['name'] }}</td>
                            <td><span class="ov-pill {{ $both ? 'ov-pill-red' : 'ov-pill-gray' }}">{{ $both ? 'Phone and email' : ucfirst($m['missing'][0] ?? '') }}</span></td>
                            <td class="ov-right">{{ ($this->addContactAction)(['memberId' => $m['member_id'], 'name' => $m['name'], 'missing' => $m['missing'] ?? []]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <p class="ov-card-foot" style="border:0">Everyone has a phone and an email.</p>
        @endif
    </div>
</div>
