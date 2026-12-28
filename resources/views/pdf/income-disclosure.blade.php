@php
    $f = $s['figures'];
    $money = fn ($c) => $c === null ? '—' : ($c < 0 ? '-' : '').'$'.number_format(intdiv(abs((int) $c), 100)).'.'.str_pad((string) (abs((int) $c) % 100), 2, '0', STR_PAD_LEFT);
    $pct = fn ($bp) => $bp === null ? '—' : intdiv((int) $bp, 100).'.'.str_pad((string) intdiv(((int) $bp) % 100, 10), 1, '0').'%';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>Income Disclosure Statement · {{ $s['label'] }} · {{ $s['version'] }}</title>
<style>
    @page { margin: 36px 40px 56px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1f2328; }
    h1 { font-size: 18px; margin: 0 0 2px; color: #231F20; }
    h2 { font-size: 12px; margin: 16px 0 6px; color: #231F20; }
    .muted { color: #57606a; }
    .head { width: 100%; border-bottom: 2px solid #990000; padding-bottom: 8px; margin-bottom: 12px; }
    .logo { display: inline-block; width: 28px; height: 28px; line-height: 28px; text-align: center; background: #990000; color: #fff; font-weight: bold; border-radius: 6px; font-size: 16px; }
    table.grid { width: 100%; border-collapse: collapse; }
    table.grid th { text-align: right; font-weight: bold; background: #f7eded; padding: 4px 5px; border-bottom: 1px solid #e3c7c7; }
    table.grid th:first-child, table.grid td:first-child { text-align: left; }
    table.grid td { padding: 4px 5px; border-bottom: 1px solid #e6e9ec; text-align: right; white-space: nowrap; }
    .key { font-size: 13px; font-weight: bold; }
    .text { white-space: pre-line; line-height: 1.45; }
    .foot { position: fixed; bottom: -36px; left: 0; right: 0; font-size: 8px; color: #57606a; }
</style>
</head>
<body>
<div class="foot">Charm Network Global · Income Disclosure Statement {{ $s['version'] }} · {{ $s['start'] }} to {{ $s['end'] }} (New York time) · Figures from CNG's commission records.</div>
<table class="head"><tr>
    <td><img src="data:image/png;base64,{{ base64_encode((string) file_get_contents(public_path('brand/seal-96.png'))) }}" alt="" style="width:30px;height:30px;vertical-align:middle"> <strong style="font-size:13px">Charm Network Global</strong></td>
    <td style="text-align:right"><h1>Income Disclosure Statement</h1><div>{{ $s['label'] }} · {{ $s['start'] }} to {{ $s['end'] }} · {{ $s['version'] }}</div></td>
</tr></table>

<div class="text">{{ $s['text'] }}</div>

<h2>At a glance</h2>
@if ($f['suppressed'])
    <p>Too few members ({{ $f['population'] }}) to show figures without revealing individual incomes.</p>
@else
    <p><span class="key">{{ $pct($f['overall']['earners_bp']) }}</span> of {{ number_format($f['population']) }} members earned any commission.
        Half of all members earned <span class="key">{{ $money($f['overall']['median']) }}</span> or less (median). The average was {{ $money($f['overall']['average']) }}.
        @if ($f['include_purchases']) Members paid CNG an average of {{ $money($f['overall']['purchases_average']) }} for the Books Package, membership, shipping, and tax; the median member's commissions minus purchases was {{ $money($f['overall']['net_median']) }}.@endif</p>
@endif

@foreach ($f['sections'] as $section)
    <h2>{{ $section['title'] }}</h2>
    <table class="grid">
        <tr><th>Group</th><th>Members</th><th>% of all</th><th>Earned any</th><th>Median</th><th>Average</th><th>Middle half</th><th>Lowest</th><th>Highest</th>@if ($f['include_purchases'])<th>Avg purchases</th>@endif</tr>
        @foreach ($section['rows'] as $r)
            <tr><td>{{ $r['label'] }}</td><td>{{ number_format($r['members']) }}</td><td>{{ $pct($r['share_bp']) }}</td><td>{{ $pct($r['earners_bp']) }}</td>
                <td>{{ $money($r['median']) }}</td><td>{{ $money($r['average']) }}</td><td>{{ $money($r['p25']) }} – {{ $money($r['p75']) }}</td>
                <td>{{ $money($r['min']) }}</td><td>{{ $money($r['max']) }}</td>@if ($f['include_purchases'])<td>{{ $money($r['purchases_average']) }}</td>@endif</tr>
        @endforeach
    </table>
@endforeach
<p class="muted" style="margin-top:10px">Groups with fewer than {{ $f['min_group'] }} members are combined with the next group so no one's income can be identified. "Middle half" is the range from the 25th to the 75th percentile. Earnings are commissions before expenses, less refunds, and chargebacks. Every member activated before the end of the period is included, whatever their status now; the company's own account is not.</p>
</body>
</html>
