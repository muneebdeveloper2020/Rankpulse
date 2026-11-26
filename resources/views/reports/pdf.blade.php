<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 36px 38px 48px; }
        body { font-family: DejaVu Sans, sans-serif; color: #1c2841; font-size: 10px; }
        .brand { color: #665ce8; font-weight: bold; font-size: 15px; margin-bottom: 28px; }
        h1 { font-size: 23px; margin: 0 0 8px; }
        .muted { color: #737f95; }
        .summary { background: #f3f3ff; padding: 16px; margin: 24px 0; }
        .summary strong { font-size: 18px; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { text-align: left; background: #eeeefe; color: #4c4a96; font-size: 9px; text-transform: uppercase; padding: 9px 6px; }
        td { border-bottom: 1px solid #e7e9f2; padding: 9px 6px; }
        .footer { position: fixed; bottom: -26px; color: #8993a7; font-size: 8px; }
    </style>
</head>
<body>
    <div class="brand">◈ RankPulse</div>
    <h1>{{ $site->name }} — Ranking report</h1>
    <div class="muted">{{ $site->domain }} · {{ $from }} to {{ $to }} · Google organic · Top {{ config('rankpulse.depth') }}</div>
    <div class="summary"><strong>{{ $rows->count() }}</strong> tracked combinations · <strong>{{ $rows->filter(fn ($row) => $row->position !== null)->count() }}</strong> found in checked depth<br><span class="muted">Each row shows its latest completed check in this period. A missing check is labelled; a site absent from the checked depth is shown separately.</span></div>
    <table>
        <thead><tr><th>Keyword</th><th>Country</th><th>Language</th><th>Device</th><th>Rank</th><th>Checked</th></tr></thead>
        <tbody>
        @forelse($rows as $row)
            <tr><td>{{ $row->term }}</td><td>{{ $row->country_code }}</td><td>{{ strtoupper($row->language_code) }}</td><td>{{ ucfirst($row->device) }}</td><td>{{ $row->check_date ? ($row->position ? '#'.$row->position : 'Outside top '.$row->depth) : 'No completed check' }}</td><td>{{ $row->check_date ?: '—' }}</td></tr>
        @empty
            <tr><td colspan="6">No active tracked combinations for this site.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="footer">Prepared for {{ $org->name }} · Positions may differ from personalized Google searches. · Generated {{ now()->utc()->format('Y-m-d H:i') }} UTC</div>
</body>
</html>
