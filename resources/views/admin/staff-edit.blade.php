@extends('admin.layout')
@section('title', $u->name)
@section('content')
<p class="small"><a href="/admin/staff">&larr; Staff</a></p>
<div class="a-head"><h1>{{ $u->name }}</h1>@if ($u->active)<span class="a-chip ok">Active</span>@else<span class="a-chip off">Off</span>@endif</div>

<section class="a-card">
    <form method="post" action="/admin/staff/{{ $u->id }}">@csrf
        <label for="s-name">Name</label>
        <input id="s-name" name="name" value="{{ old('name', $u->name) }}" maxlength="80" required>
        <label for="s-email">Email</label>
        <input id="s-email" name="email" type="email" value="{{ old('email', $u->email) }}" maxlength="190" required>
        <label for="s-phone">Phone</label>
        <input id="s-phone" name="phone" inputmode="tel" value="{{ old('phone', $u->phone ? \App\Support\Phone::pretty($u->phone) : '') }}" maxlength="20">
        <label for="s-role">Role</label>
        <select id="s-role" name="role_id" required>
            @foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id', $u->role_id) == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <fieldset class="a-checks mt">
            <label><input type="checkbox" name="sms_hand_posting" value="1" @checked($u->sms_hand_posting)> SMS when a post needs hand-posting</label>
        </fieldset>
        <button class="a-btn">Save</button>
    </form>
</section>

<section class="a-card">
    <h2>Access</h2>
    <p class="small muted">Last sign-in: {{ $u->last_login_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') ?? 'never' }} · Authenticator app: {{ $u->hasTotp() ? 'on' : 'off' }}</p>
    <div class="a-actions wrap">
        <form method="post" action="/admin/staff/{{ $u->id }}/toggle" data-confirm="{{ $u->active ? 'Deactivate '.$u->name.'? They are signed out at once.' : 'Let '.$u->name.' sign in again?' }}">@csrf
            <button class="a-btn sm {{ $u->active ? 'ghost' : '' }}">{{ $u->active ? 'Deactivate' : 'Activate' }}</button></form>
        <form method="post" action="/admin/staff/{{ $u->id }}/view-as" data-confirm="See the admin exactly as {{ $u->name }} sees it, for up to an hour?">@csrf<button class="a-btn sm ghost"><i class="fas fa-user-secret"></i> View as</button></form>
        <form method="post" action="/admin/staff/{{ $u->id }}/sign-out">@csrf<button class="a-btn sm ghost">Sign out everywhere</button></form>
        <form method="post" action="/admin/staff/{{ $u->id }}/invite" data-confirm="Make a new invite link? They will set a new password with it.">@csrf<button class="a-btn sm ghost">New invite link</button></form>
        @if ($u->hasTotp())
            <form method="post" action="/admin/staff/{{ $u->id }}/reset-totp" data-confirm="Remove {{ $u->name }}'s authenticator app (for a lost phone)?">@csrf<button class="a-btn sm ghost">Remove authenticator app</button></form>
        @endif
    </div>
</section>
@endsection
