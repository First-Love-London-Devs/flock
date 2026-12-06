{{-- One light: icon + words, never colour alone. $state red|amber|green|grey (not started), $text the words, $why optional reasons. --}}
@php
    $state = in_array($state ?? null, ['red', 'amber', 'green', 'grey'], true) ? $state : 'amber';
    $icon = ['green' => 'heroicon-s-check-circle', 'amber' => 'heroicon-s-exclamation-circle', 'red' => 'heroicon-s-x-circle', 'grey' => 'heroicon-s-minus-circle'][$state];
    $label = ['green' => 'All good', 'amber' => 'Needs a look', 'red' => 'Needs fixing', 'grey' => 'Not started'][$state];
    $text = filled($text ?? null) ? $text : $label;
@endphp
<span class="ov-light ov-{{ $state }}-txt">
    <x-filament::icon :icon="$icon" :label="$label" />
    <span>
        <span>{{ $text }}</span>
        @if (! empty($why))<span class="ov-light-why">{{ $why }}</span>@endif
    </span>
</span>
