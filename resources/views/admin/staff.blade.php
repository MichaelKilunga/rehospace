@extends('admin.layout')
@section('title', 'Staff')
@section('content')
<div class="a-head"><h1>Staff</h1><a class="a-btn sm ghost" href="/admin/roles"><i class="fas fa-user-shield"></i> Roles and access</a></div>

@unless ($on)
    <div class="a-note mb">Staff sign-in is <strong>OFF</strong>. You can add people now; they can sign in once you switch on <em>Staff sign-in</em> on the <a href="/admin#switches">Home page</a>.</div>
@endunless

@if ($invite)
    <section class="a-card">
        <h2><i class="fas fa-link"></i> Invite link for {{ $invite['name'] }}</h2>
        <p class="small">Works once, for {{ \App\Models\StaffInvite::HOURS }} hours. It is shown only now: copy it if you need to send it yourself.</p>
        <input readonly value="{{ $invite['url'] }}" onclick="this.select()" aria-label="Invite link">
    </section>
@endif

<section class="a-card">
    @forelse ($staff as $u)
        <a class="a-row a-rowlink" href="/admin/staff/{{ $u->id }}">
            <span><strong>{{ $u->name }}</strong>
                <small class="muted">{{ $u->role?->name ?? 'No role' }} · {{ $u->email }}{{ $u->phone ? ' · '.\App\Support\Phone::pretty($u->phone) : '' }}</small>
                <small class="muted">Last sign-in: {{ $u->last_login_at?->timezone('Africa/Dar_es_Salaam')->format('d M H:i') ?? 'never' }}{{ $u->hasTotp() ? ' · app on' : '' }}{{ $u->sms_hand_posting ? ' · hand-posting SMS' : '' }}</small>
            </span>
            @if ($u->active)<span class="a-chip ok">Active</span>@else<span class="a-chip off">Off</span>@endif
        </a>
    @empty
        <p class="muted">No staff yet.</p>
    @endforelse
</section>

<section class="a-card">
    <h2><i class="fas fa-user-plus"></i> Add a staff member</h2>
    <p class="small muted">They get an SMS with a link to set their own password. They sign in with email + password, or with an SMS code to their phone.</p>
    <form method="post" action="/admin/staff">@csrf
        <label for="s-name">Name</label>
        <input id="s-name" name="name" value="{{ old('name') }}" maxlength="80" required>
        <label for="s-email">Email</label>
        <input id="s-email" name="email" type="email" value="{{ old('email') }}" maxlength="190" required>
        <label for="s-phone">Phone (for sign-in codes and alerts)</label>
        <input id="s-phone" name="phone" inputmode="tel" value="{{ old('phone') }}" maxlength="20" placeholder="0712 345 678">
        <label for="s-role">Role</label>
        <select id="s-role" name="role_id" required>
            @foreach ($roles as $r)<option value="{{ $r->id }}" @selected(old('role_id') == $r->id)>{{ $r->name }}</option>@endforeach
        </select>
        <button class="a-btn mt">Add and send invite</button>
    </form>
</section>
@endsection
