<div class="ov-legend" aria-label="What the lights mean">
    @include('filament.oversight.partials.light', ['state' => 'green', 'text' => 'All good'])
    @include('filament.oversight.partials.light', ['state' => 'amber', 'text' => 'Needs a look'])
    @include('filament.oversight.partials.light', ['state' => 'red', 'text' => 'Needs fixing'])
    @include('filament.oversight.partials.light', ['state' => 'grey', 'text' => 'Not started'])
</div>
