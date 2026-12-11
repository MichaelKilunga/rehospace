@extends('admin.layout')
@section('title', 'Password')
@section('content')
<div class="a-card a-narrow">
    <h1>{{ $hasPassword ? 'Change password' : 'Set a password' }}</h1>
    <p>You will sign in with <strong>{{ $email }}</strong> and this password, without SMS.</p>
    <form method="post" action="/admin/password">@csrf
        @if ($hasPassword)
            <label for="current">Current password</label>
            <input id="current" name="current" type="password" autocomplete="current-password" required>
        @endif
        <label for="password">New password (10 characters or more)</label>
        <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required>
        <label for="password_confirmation">Type the new password again</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required>
        <button class="a-btn wide mt">Save</button>
    </form>
</div>
@endsection
