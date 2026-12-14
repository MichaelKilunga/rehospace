@extends('admin.layout')
@section('title', 'Set your password')
@section('content')
<div class="a-card a-narrow">
    @if (! $invite)
        <h1>This link no longer works</h1>
        <p>It was already used or is more than {{ \App\Models\StaffInvite::HOURS }} hours old. Ask the owner for a new invite link.</p>
        <p><a href="/admin/login">Go to sign in</a></p>
    @else
        <h1>Welcome, {{ $invite->user->name }}</h1>
        <p>Set a password for <strong>{{ $invite->user->email }}</strong>. You will use it to sign in to RehoSpace Admin.</p>
        <form method="post" action="/admin/invite/{{ $token }}">@csrf
            <label for="new">Password (10 characters or more)</label>
            <input id="new" name="password" type="password" autocomplete="new-password" minlength="10" required autofocus>
            <label for="new2">Password again</label>
            <input id="new2" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required>
            <button class="a-btn wide mt">Save password</button>
        </form>
    @endif
</div>
@endsection
