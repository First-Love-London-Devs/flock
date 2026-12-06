{{-- A light from the report: ['state' => ..., 'reasons' => [...]]. First reason is the words, the rest go underneath. --}}
@php
    $reasons = array_values(array_filter($light['reasons'] ?? [], 'filled'));
    $words = $reasons[0] ?? ($fallback ?? null);
    $why = count($reasons) > 1 ? implode(' · ', array_slice($reasons, 1)) : null;
@endphp
@include('filament.oversight.partials.light', ['state' => $light['state'] ?? null, 'text' => $words, 'why' => $why])
