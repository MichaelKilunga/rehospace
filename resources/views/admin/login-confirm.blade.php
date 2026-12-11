@extends('admin.layout')
@section('title', 'Sign in')
@section('content')
<div class="a-card a-narrow">
    <h1>One more step</h1>
    <form method="post" action="/admin/login/confirm">@csrf
        @if ($via === 'password')
            <label for="code">Code from the authenticator app</label>
            <input id="code" name="code" autocomplete="one-time-code" maxlength="20" required autofocus>
            <p class="muted small">Lost the phone? Type one of your recovery codes instead.</p>
        @else
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required autofocus>
        @endif
        <button class="a-btn wide mt">Sign in</button>
    </form>
    <p class="small mt"><a href="/admin/login">Start again</a></p>
</div>
@endsection
