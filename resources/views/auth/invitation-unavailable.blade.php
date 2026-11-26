<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title>Invitation unavailable · RankPulse</title>
    <link rel="stylesheet" href="{{ asset('css/rankpulse.css') }}">
</head>
<body class="auth-body">
<div class="auth-panel">
    <div class="auth-left">
        <span class="brand auth-brand"><span class="brand-mark">◈</span><span>rank<span class="brand-light">pulse</span><small>Search intelligence</small></span></span>
        <div><div class="eyebrow light">TEAM &amp; ACCESS</div><h1>Invitation<br><em>unavailable.</em></h1></div>
        <div class="auth-foot">Single-use invitation</div>
    </div>
    <div class="auth-right">
        <div class="auth-form">
            <div class="eyebrow">INVITATION</div>
            <h2>This link can't be used</h2>
            <p class="muted">{{ $message }}</p>
            @if($signedIn)
                <form method="post" action="{{ route('logout') }}">@csrf<button class="btn primary full" type="submit">Sign out</button></form>
            @else
                <a class="btn primary full" href="{{ route('login') }}">Go to sign in</a>
            @endif
        </div>
    </div>
</div>
</body>
</html>
