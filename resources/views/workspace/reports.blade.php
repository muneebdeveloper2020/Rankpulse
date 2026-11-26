@extends('layouts.app')
@section('title', 'Reports')
@section('crumb', 'Reports')
@section('content')
<div class="page-head"><div><div class="eyebrow">CLIENT COMMUNICATION</div><h1>Reports that tell the truth<span class="accent-dot">.</span></h1><p>Download a date-bound PDF or schedule email delivery from real collected rankings.</p></div><a class="btn" href="{{ route('exports.csv') }}">⇩ Download CSV</a></div>
<div class="section-grid">
    <section class="detail-stack">
        <div class="panel pad">
            <div class="eyebrow">ON DEMAND</div><h2 style="font-size:17px">Download a client report</h2>
            <p class="muted" style="font-size:11px;margin:9px 0 20px">Positions show the latest successful check inside your chosen date range. Missing checks are labelled.</p>
            <form method="get" action="{{ route('reports.pdf') }}" class="form-grid">
                <label class="field">Site<select name="site" required>@foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->name }}</option>@endforeach</select></label>
                <label class="field">Date range<select name="days"><option value="7">Last 7 days</option><option value="30" selected>Last 30 days</option><option value="90">Last 90 days</option></select></label>
                <div class="form-actions"><button class="btn primary" type="submit" {{ $sites->isEmpty()?'disabled':'' }}>⇩ Download PDF</button></div>
            </form>
        </div>
        <div class="panel">
            <div class="panel-head"><div><div class="eyebrow">DELIVERY HISTORY</div><h2>Recent sends</h2></div></div>
            @if($deliveries->isEmpty())
                <div class="empty-state"><div class="empty-icon">▤</div><h3>No reports sent yet</h3><p>Scheduled reports and any delivery errors will appear here.</p></div>
            @else
                <div class="table-wrap"><table><thead><tr><th>Recipient</th><th>Status</th><th>Created</th><th>Details</th></tr></thead><tbody>
                    @foreach($deliveries as $delivery)<tr><td>{{ $delivery->recipient_email }}</td><td><span class="status {{ $delivery->status==='sent'?'found':'failed' }}">{{ ucfirst($delivery->status) }}</span></td><td>{{ $delivery->created_at }}</td><td class="muted">{{ $delivery->error_message ?: '—' }}</td></tr>@endforeach
                </tbody></table></div>
            @endif
        </div>
    </section>
    <aside class="detail-stack">
        @if($canEdit)
        <div class="panel pad">
            <div class="eyebrow">AUTOMATE UPDATES</div><h2 style="font-size:17px">Schedule email reports</h2>
            <p class="muted" style="font-size:11px;line-height:1.7;margin:10px 0 20px">Reports are sent by the Hostinger cron job. Configure server email before enabling delivery.</p>
            <form method="post" action="{{ route('reports.schedule') }}">@csrf
                <label class="field">Site<select name="site_id" required>@foreach($sites as $site)<option value="{{ $site->id }}">{{ $site->name }}</option>@endforeach</select></label>
                <label class="field" style="margin-top:14px">Recipient email<input type="email" name="recipient_email" required placeholder="client@example.com"></label>
                <label class="field" style="margin-top:14px">Frequency<select name="frequency"><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select></label>
                <button class="btn primary full" style="margin-top:17px" type="submit" {{ $sites->isEmpty()?'disabled':'' }}>Create schedule <span>→</span></button>
            </form>
        </div>
        @endif
        <div class="panel pad"><div class="eyebrow">ACTIVE SCHEDULES</div><strong>{{ $schedules->where('active', true)->count() }}</strong><p class="helper">Scheduled for future delivery. Paused schedules stay in your workspace until archived.</p></div>
    </aside>
</div>
<section class="panel pad" style="margin-top:18px">
    <div class="panel-head" style="padding:0 0 18px"><div><div class="eyebrow">SCHEDULE MANAGEMENT</div><h2 style="font-size:16px">Email delivery</h2></div></div>
    @forelse($schedules as $schedule)
        <div class="site-meta" style="display:block;padding:18px 0;border-top:1px solid var(--line)">
            <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap"><strong>{{ $schedule->site_name }}</strong><span class="status {{ $schedule->active?'found':'waiting' }}">{{ $schedule->active?'Active':'Paused' }}</span></div>
            <p class="helper">Next due: {{ $schedule->active ? $schedule->next_send_at : 'Paused' }}</p>
            @if($canEdit)
            <form method="post" action="{{ route('reports.update',$schedule->id) }}" class="form-grid" style="margin-top:12px">@csrf @method('PATCH')
                <label class="field">Recipient email<input type="email" name="recipient_email" value="{{ $schedule->recipient_email }}" required></label>
                <label class="field">Frequency<select name="frequency"><option value="weekly" {{ $schedule->frequency==='weekly'?'selected':'' }}>Weekly</option><option value="monthly" {{ $schedule->frequency==='monthly'?'selected':'' }}>Monthly</option></select></label>
                <div class="form-actions"><button class="btn" type="submit">Save changes</button></div>
            </form>
            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
                <form method="post" action="{{ route('reports.toggle',$schedule->id) }}">@csrf @method('PATCH')<button class="btn" type="submit">{{ $schedule->active ? 'Pause delivery' : 'Resume delivery' }}</button></form>
                <form method="post" action="{{ route('reports.archive',$schedule->id) }}" onsubmit="return confirm('Archive this report schedule? Delivery history will remain available.')">@csrf @method('DELETE')<button class="btn" type="submit">Archive</button></form>
            </div>
            @else
            <p class="helper">{{ $schedule->recipient_email }} · {{ ucfirst($schedule->frequency) }}</p>
            @endif
        </div>
    @empty
        <p class="helper">No report schedules created yet.</p>
    @endforelse
</section>
@endsection
