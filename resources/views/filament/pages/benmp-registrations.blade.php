<x-filament-panels::page>
    @php
        $data = $this->data;
        $chips = ['all' => 'All', 'existing' => 'Already a partner', 'new' => 'New partner'];
        $formUrl = \App\Support\Benmp\Benmp::domain() ? 'https://'.\App\Support\Benmp\Benmp::domain().'/benmp' : null;
    @endphp

    <div class="flex flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500 dark:text-gray-400">
                <span class="font-semibold text-gray-900 dark:text-white">{{ number_format($data['total']) }}</span>
                {{ \Illuminate\Support\Str::plural('registration', $data['total']) }}
                @if ($data['search'] !== '') matching "{{ $data['search'] }}" @endif
                @if ($data['region']) · {{ $data['region'] }} @endif
                @if ($formUrl) · Form: <a href="{{ $formUrl }}" target="_blank" class="text-primary-600 underline">{{ $formUrl }}</a> @endif
            </p>
            <x-filament::button wire:click="export" icon="heroicon-o-arrow-down-tray" :disabled="$data['total'] === 0">
                Export to CSV
            </x-filament::button>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <div class="flex flex-wrap gap-2">
                @foreach ($chips as $value => $label)
                    <x-filament::button
                        size="sm"
                        :color="$partner === $value ? 'primary' : 'gray'"
                        :outlined="$partner !== $value"
                        wire:click="setPartner('{{ $value }}')"
                    >
                        {{ $label }} ({{ $data['partner_counts'][$value] }})
                    </x-filament::button>
                @endforeach
            </div>
            <div class="min-w-[16rem] flex-1">
                <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                    <x-filament::input
                        type="search"
                        wire:model.live.debounce.400ms="search"
                        placeholder="Search name, phone, service, amount…"
                        maxlength="100"
                    />
                </x-filament::input.wrapper>
            </div>
        </div>

        @forelse ($data['groups'] as $group)
            <x-filament::section collapsible :collapsed="$group['count'] === 0">
                <x-slot name="heading">
                    {{ $group['name'] }}
                    <span class="ml-1 text-sm font-normal text-gray-500">({{ $group['count'] }})</span>
                    @if (! $group['on_form'] && ! $group['no_service'])
                        <span class="ml-2 text-xs font-normal text-warning-600">not on the form's list any more</span>
                    @endif
                </x-slot>

                @if ($group['count'] === 0)
                    <p class="text-sm text-gray-500 dark:text-gray-400">Nobody has registered from here yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-left dark:border-gray-700">
                                    <th class="py-2 pr-4 font-semibold">Name</th>
                                    <th class="py-2 pr-4 font-semibold">Partner</th>
                                    <th class="py-2 pr-4 font-semibold">Telephone</th>
                                    <th class="py-2 pr-4 font-semibold">WhatsApp</th>
                                    <th class="py-2 pr-4 font-semibold text-right">Monthly</th>
                                    <th class="py-2 pr-4 font-semibold">Payment</th>
                                    <th class="py-2 font-semibold">Registered</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($group['responses'] as $r)
                                    @php $a = collect($r['answers'])->pluck('value', 'label'); @endphp
                                    <tr class="border-b border-gray-100 dark:border-gray-800">
                                        <td class="py-2 pr-4 font-medium text-gray-900 dark:text-white">{{ $r['name'] }}</td>
                                        <td class="py-2 pr-4">
                                            @if ($r['partner_status'] === 'new')
                                                <x-filament::badge color="success">New</x-filament::badge>
                                            @elseif ($r['partner_status'] === 'existing')
                                                <x-filament::badge color="gray">Already a partner</x-filament::badge>
                                            @endif
                                        </td>
                                        <td class="py-2 pr-4 whitespace-nowrap">{{ $a['Telephone number'] ?? '' }}</td>
                                        <td class="py-2 pr-4 whitespace-nowrap">{{ $a['WhatsApp number'] ?? '' }}</td>
                                        <td class="py-2 pr-4 text-right">{{ $a['Monthly amount you would like to donate'] ?? '' }}</td>
                                        <td class="py-2 pr-4">{{ $a['Mode of payment'] ?? '' }}</td>
                                        <td class="py-2 whitespace-nowrap text-gray-500">{{ $r['submitted_label'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>
        @empty
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    @if ($data['search'] !== '' || $partner !== 'all')
                        No registrations match. Clear the search or pick All.
                    @else
                        No registrations yet.
                    @endif
                </p>
            </x-filament::section>
        @endforelse
    </div>
</x-filament-panels::page>
