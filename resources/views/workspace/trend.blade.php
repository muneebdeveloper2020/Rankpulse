<section class="panel trend-panel" style="margin-top:18px">
    <div class="panel-head"><div><div class="eyebrow">SEARCH TRAJECTORY</div><h2>Found in top {{ config('rankpulse.depth') }} over time</h2></div><span class="muted" style="font-size:11px">Daily completed checks in selected range</span></div>
    @if($trend->isEmpty())
        <div class="trend-empty">Your visibility trend will appear after successful collections.</div>
    @else
        <div class="trend-chart" role="img" aria-label="Daily percentage of completed combinations found in top {{ config('rankpulse.depth') }}">
            @foreach($trend as $day)
                <div class="trend-col" title="{{ $day['date'] }}: {{ $day['found'] }} of {{ $day['checked'] }} found"><span>{{ $day['percent'] }}%</span><i style="height:{{ max(4,$day['percent']) }}%"></i><small>{{ \Carbon\Carbon::parse($day['date'])->format('M j') }}</small></div>
            @endforeach
        </div>
    @endif
</section>
<div class="movement-strip"><span><i class="move-up"></i> Improved <strong>{{ $metrics['improved'] }}</strong></span><span><i class="move-down"></i> Declined <strong>{{ $metrics['declined'] }}</strong></span><span><i class="move-neutral"></i> Unchanged <strong>{{ $metrics['unchanged'] }}</strong></span><span><i class="move-new"></i> Newly found <strong>{{ $metrics['newly_found'] }}</strong></span><span><i class="move-lost"></i> Lost <strong>{{ $metrics['lost'] }}</strong></span></div>
