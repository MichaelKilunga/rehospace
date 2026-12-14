@extends('admin.layout')
@section('title', 'Sign in')
@section('content')
<div class="a-card a-narrow">
    <h1>Sign in</h1>
    <nav class="a-tabs" aria-label="Sign-in method">
        <a href="/admin/login" class="{{ $via === 'email' ? 'on' : '' }}" @if ($via === 'email') aria-current="page" @endif><i class="fas fa-envelope"></i> Email</a>
        <a href="/admin/login?via=sms" class="{{ $via === 'sms' ? 'on' : '' }}" @if ($via === 'sms') aria-current="page" @endif><i class="fas fa-comment-sms"></i> SMS</a>
    </nav>

    @if ($via === 'email')
        @if (! $hasPassword)
            <p class="a-note">No password is set yet. Sign in once by <a href="/admin/login?via=sms">SMS</a>, then set one under <strong>Password</strong>.</p>
        @endif
        <form method="post" action="/admin/login/password">@csrf
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="a-btn wide mt">Sign in</button>
        </form>
    @else
        <p>We will text a 6-digit code to your phone. Each code uses SMS credit.</p>
        <form method="post" action="/admin/login/send">@csrf
            <label for="phone">Your phone number</label>
            <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" value="{{ old('phone') }}" maxlength="20" required @unless ($sent) autofocus @endunless>
            <button class="a-btn {{ $sent ? 'ghost' : '' }}">{{ $sent ? 'Send another code' : 'Send code' }}</button>
        </form>
        @if ($sent)
            <form method="post" action="/admin/login/verify" class="mt">@csrf
                <label for="code">Code from the SMS</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9 ]*" required autofocus>
                <button class="a-btn">Sign in</button>
            </form>
        @endif
    @endif
</div>
@endsection
