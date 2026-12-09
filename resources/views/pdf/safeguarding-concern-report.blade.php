<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Initial Safeguarding Concern Report</title>
<style>
    @page { margin: 36px 36px 48px 36px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #1a1a1a; line-height: 1.35; }
    .head { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
    .head td { vertical-align: middle; }
    .meta { border-collapse: collapse; float: right; }
    .meta td { border: 1px solid #bbb; padding: 3px 7px; font-size: 8.5pt; }
    .meta td.k { background: #eceef1; font-weight: bold; }
    h1 { font-size: 15pt; margin: 6px 0 12px; }
    h2 { font-size: 11pt; margin: 16px 0 6px; padding: 4px 6px; background: #121418; color: #fff; }
    h3 { font-size: 9.5pt; margin: 10px 0 4px; }
    table.rows { width: 100%; border-collapse: collapse; }
    table.rows td { border: 1px solid #ccc; padding: 5px 7px; vertical-align: top; }
    table.rows td.k { width: 36%; background: #f4f5f7; font-weight: bold; }
    .none { color: #888; font-style: italic; }
    tr { page-break-inside: avoid; }
    h2 { page-break-after: avoid; }
    .section { page-break-inside: avoid; }
    td { word-wrap: break-word; }
</style>
</head>
<body>
<table class="head">
    <tr>
        <td style="font-size: 12pt; font-weight: bold;">{{ $church }}</td>
        <td>
            <table class="meta">
                <tr><td class="k">Form</td><td>Initial Safeguarding Concern Report</td></tr>
                <tr><td class="k">Classification</td><td>Strictly confidential</td></tr>
                <tr><td class="k">Report created</td><td>{{ $created }}</td></tr>
                <tr><td class="k">Church branch</td><td>{{ $branch ?? 'Not provided' }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<div style="clear: both;"></div>
<h1>{{ $church }} Initial Safeguarding Concern Report</h1>

@foreach ($sections as $section)
<div class="section">
    <h2>{{ $section['title'] }}</h2>
    @if (array_key_exists('people', $section))
        @forelse ($section['people'] as $i => $person)
            <h3>Person {{ $i + 1 }}</h3>
            <table class="rows">
                @foreach ($person as [$label, $value])
                    <tr><td class="k">{{ $label }}</td><td>@if ($value === null)<span class="none">Not provided</span>@else{!! nl2br(e($value), false) !!}@endif</td></tr>
                @endforeach
            </table>
        @empty
            <table class="rows"><tr><td><span class="none">Not provided</span></td></tr></table>
        @endforelse
    @endif
    @if ($section['rows'] !== [])
        <table class="rows">
            @foreach ($section['rows'] as [$label, $value])
                <tr><td class="k">{{ $label }}</td><td>@if ($value === null)<span class="none">Not provided</span>@else{!! nl2br(e($value), false) !!}@endif</td></tr>
            @endforeach
        </table>
    @endif
</div>
@endforeach
</body>
</html>
