<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ __('Commission statement') }} · {{ $s['label'] }} · #{{ $s['member']['id'] }}</title>
<style>
    @page { margin: 36px 40px 56px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2328; }
    h1 { font-size: 18px; margin: 0 0 2px; color: #231F20; }
    h2 { font-size: 12px; margin: 18px 0 6px; color: #231F20; }
    .muted { color: #57606a; }
    .head { width: 100%; border-bottom: 2px solid #990000; padding-bottom: 8px; margin-bottom: 12px; }
    .head td { vertical-align: top; }
    .logo { display: inline-block; width: 28px; height: 28px; line-height: 28px; text-align: center; background: #990000; color: #fff; font-weight: bold; border-radius: 6px; font-size: 16px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th { text-align: left; font-weight: bold; background: #f7eded; padding: 5px 6px; border-bottom: 1px solid #e3c7c7; }
    table.grid td { padding: 4px 6px; border-bottom: 1px solid #e6e9ec; }
    .r { text-align: right; }
    .nw { white-space: nowrap; }
    .neg { color: #b42318; }
    .tiles { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
    .tiles td { border: 1px solid #d0d7de; border-radius: 6px; padding: 8px; width: 25%; }
    .tiles .v { font-size: 14px; font-weight: bold; }
    .total td { font-weight: bold; border-top: 1px solid #57606a; }
    .foot { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8px; color: #57606a; }
</style>
</head>
<body>
<div class="foot">{{ __('Charm Network Global · Commission statement for :name (#:id) · :month · Issued :date. This statement is for your records. It is not a tax form; your 1099-NEC (US) is issued each January.', ['name' => $s['member']['name'], 'id' => $s['member']['id'], 'month' => $s['label'], 'date' => $s['issued']->format('M j, Y')]) }}</div>

<table class="head">
    <tr>
        <td><img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('brand/seal-96.png'))) }}" alt="" style="width:30px;height:30px;vertical-align:middle"> <strong style="font-size:13px">Charm Network Global</strong><br><span class="muted">{{ __('Distributor back office') }}</span></td>
        <td class="r">
            <h1>{{ __('Commission statement') }}</h1>
            <div>{{ $s['label'] }} · {{ $s['from']->format('M j') }}–{{ $s['to']->format('M j, Y') }} ({{ __('New York time') }})</div>
            <div><strong>{{ $s['member']['name'] }}</strong> · {{ __('Member ID') }} {{ $s['member']['id'] }}</div>
        </td>
    </tr>
</table>

<table class="tiles">
    <tr>
        <td><div class="muted">{{ __('Earned this month (net)') }}</div><div class="v">{{ $s['earnedNet']->format() }}</div></td>
        <td><div class="muted">{{ __('Paid out this month') }}</div><div class="v">{{ $s['paidOut']->format() }}</div></td>
        <td><div class="muted">{{ __('Balance at month end') }}</div><div class="v">{{ $s['closing']->format() }}</div><div class="muted">{{ __(':released released · :held still in hold', ['released' => $s['releasedAtClose']->format(), 'held' => $s['heldAtClose']->format()]) }}</div></td>
        <td><div class="muted">{{ __('Year to date') }}</div><div class="v">{{ $s['ytd']['earnedNet']->format() }}</div><div class="muted">{{ __(':paid paid out', ['paid' => $s['ytd']['paidOut']->format()]) }}</div></td>
    </tr>
</table>

<h2>{{ __('Summary') }}</h2>
<table class="grid">
    <thead><tr><th>{{ __('Type') }}</th><th class="r">{{ __('Lines') }}</th><th class="r">{{ __('Before deflation') }}</th><th class="r">{{ __('Amount') }}</th></tr></thead>
    <tbody>
        <tr><td>{{ __('Opening balance') }}</td><td></td><td></td><td class="r">{{ $s['opening']->format() }}</td></tr>
        @forelse ($s['summary'] as $row)
            <tr><td>{{ __($row['label']) }}</td><td class="r">{{ $row['count'] }}</td><td class="r">{{ $row['gross']->format() }}</td><td class="r {{ $row['net']->isNegative() ? 'neg' : '' }}">{{ $row['net']->format() }}</td></tr>
        @empty
            <tr><td colspan="4" class="muted">{{ __('No activity this month.') }}</td></tr>
        @endforelse
        <tr class="total"><td>{{ __('Closing balance') }}</td><td></td><td></td><td class="r">{{ $s['closing']->format() }}</td></tr>
    </tbody>
</table>
@if ($s['deflation']->cents !== 0)
    <p class="muted">{{ __('Deflation on Levels 2–5 this month: :amount (the plan pays half rate above each bracket).', ['amount' => $s['deflation']->format()]) }}</p>
@endif

<h2>{{ __('Every line') }}</h2>
<table class="grid">
    <thead><tr><th>{{ __('Date') }}</th><th>{{ __('Type') }}</th><th>{{ __('Detail') }}</th><th>{{ __('From') }}</th><th class="r">{{ __('Amount') }}</th><th>{{ __('Released') }}</th></tr></thead>
    <tbody>
        @forelse ($s['lines'] as $l)
            <tr>
                <td class="nw">{{ $l['date'] }}</td><td>{{ __($l['kind']) }}</td><td>{{ $l['detail'] }}</td><td>{{ $l['from'] ?? '—' }}</td>
                <td class="r nw {{ $l['net']->isNegative() ? 'neg' : '' }}">{{ $l['net']->format() }}</td><td class="nw">{{ $l['release'] }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('No activity this month.') }}</td></tr>
        @endforelse
    </tbody>
</table>
</body>
</html>
