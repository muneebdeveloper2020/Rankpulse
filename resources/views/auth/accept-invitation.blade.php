<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="same-origin">
    <title>Accept invitation · RankPulse</title>
    <link rel="stylesheet" href="{{ asset('css/rankpulse.css') }}">
</head>
<body class="auth-body">
<div class="auth-panel">
    <div class="auth-left">
        <span class="brand auth-brand"><span class="brand-mark">◈</span><span>rank<span class="brand-light">pulse</span><small>Search intelligence</small></span></span>
        <div><div class="eyebrow light">YOU'RE INVITED</div><h1>Join your team.<br><em>See what ranks.</em></h1><p>{{ $role->summary() }}</p></div>
        <div class="auth-foot">Single-use invitation</div>
    </div>
    <div class="auth-right">
        <div class="auth-form">
            <div class="eyebrow">ACCEPT INVITATION</div>
            <h2>Join {{ $workspaceName }}</h2>
            <p class="muted">You were invited as {{ $role->label() }}. Choose your own password to finish.</p>
            @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <form method="post" action="{{ route('invitations.accept', $token) }}">
                @csrf
                <label>Email address<input type="email" value="{{ $invitation->email }}" readonly autocomplete="username"></label>
                <label>Your name<input name="name" value="{{ old('name', $invitation->name) }}" required maxlength="120" autocomplete="name"></label>
                <label>Password <small>12 characters minimum</small><input type="password" name="password" required minlength="12" autocomplete="new-password" placeholder="Create a secure password"></label>
                <label>Confirm password<input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password" placeholder="Repeat your password"></label>
                <button class="btn primary full" type="submit">Accept invitation <span>→</span></button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
