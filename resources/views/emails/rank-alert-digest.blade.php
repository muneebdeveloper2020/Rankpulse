RankPulse daily ranking alerts ({{ $digestDate }})

@foreach($alerts as $alert)
• {{ $alert->site_name }} / {{ $alert->term }}: {{ match($alert->type) { 'rank_drop' => 'Rank dropped', 'left_top_10' => 'Left top 10', 'left_top_20' => 'Left top 20', 'url_changed' => 'Ranking URL changed', default => $alert->type } }} ({{ $alert->previous_position ?? 'outside top 20' }} → {{ $alert->current_position ?? 'outside top 20' }})
@if($alert->type === 'url_changed')
  {{ $alert->previous_url }} → {{ $alert->current_url }}
@endif
@endforeach

Open RankPulse: {{ route('dashboard') }}
