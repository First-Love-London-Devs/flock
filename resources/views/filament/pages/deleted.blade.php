<x-filament-panels::page>
    @php $counts = $this->counts(); @endphp

    @if ($counts)
        <x-filament::tabs label="Kinds of deleted record">
            @foreach (\App\Support\DeletedRecords::TYPES as $key => [$label])
                @if (isset($counts[$key]) || $key === $this->type)
                    <x-filament::tabs.item
                        tag="a"
                        :href="\App\Filament\Pages\Deleted::getUrl(['type' => $key])"
                        :active="$key === $this->type"
                        :badge="$counts[$key] ?? null"
                    >
                        {{ $label }}
                    </x-filament::tabs.item>
                @endif
            @endforeach
        </x-filament::tabs>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
