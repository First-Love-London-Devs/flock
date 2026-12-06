@php
    // The sidebar always shows the Flock logo beside the church's name, so a
    // church without its own logo never gets a broken-image box.
    try {
        $name = \App\Models\Setting::get('church_name', 'Flock') ?: 'Flock';
    } catch (\Throwable $e) {
        $name = 'Flock';
    }
@endphp

<div style="display:flex;align-items:center;gap:0.5rem;min-width:0;">
    <img src="{{ asset('images/flock-logo-128.png') }}" alt="Flock" width="32" height="32"
         style="width:2rem;height:2rem;flex-shrink:0;border-radius:0.5rem;" />
    <span class="font-bold text-lg" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">{{ $name }}</span>
</div>
