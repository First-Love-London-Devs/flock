<x-filament-panels::page>
    @include('filament.oversight.partials.styles')

    <div wire:init="load">
    @if (! $ready)
        @include('filament.oversight.partials.loading')
    @else
        @php
            $c = $this->summary();
            $tabLight = ['setup' => $c['setup'], 'leaders' => $c['leaders'], 'attendance' => $c['attendance']];
            $d = $this->tabData();
        @endphp
        <div class="ov">
            <div class="ov-toolbar">
                <p class="ov-sub">{{ $c['network'] }}</p>
                @include('filament.oversight.partials.legend')
            </div>

            <div class="ov-chips" role="tablist" aria-label="Church">
                @foreach (\App\Filament\Pages\Oversight\Church::TABS as $key => $label)
                    @php $state = $tabLight[$key]['state'] ?? 'amber'; @endphp
                    <button type="button" role="tab" class="ov-chip" wire:click="setTab('{{ $key }}')" aria-current="{{ $this->tab === $key ? 'page' : 'false' }}" aria-selected="{{ $this->tab === $key ? 'true' : 'false' }}">
                        {{ $label }}
                        <span class="ov-{{ $state }}-txt" style="display:inline-flex">
                            <x-filament::icon :icon="['green' => 'heroicon-s-check-circle', 'amber' => 'heroicon-s-exclamation-circle', 'red' => 'heroicon-s-x-circle', 'grey' => 'heroicon-s-minus-circle'][$state] ?? 'heroicon-s-exclamation-circle'" :label="['green' => 'All good', 'amber' => 'Needs a look', 'red' => 'Needs fixing', 'grey' => 'Not started'][$state] ?? ''" style="width:1rem;height:1rem" />
                        </span>
                    </button>
                @endforeach
            </div>

            @include('filament.oversight.church.'.$this->tab, ['d' => $d, 'c' => $c])
        </div>
    @endif
    </div>

</x-filament-panels::page>
