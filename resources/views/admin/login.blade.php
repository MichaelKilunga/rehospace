@extends('admin.layout')
@section('title', 'Ingia')
@section('content')
<div class="a-card a-narrow">
    <h1>Ingia</h1>
    <nav class="a-tabs" aria-label="Njia ya kuingia">
        <a href="/admin/login" class="{{ $via === 'email' ? 'on' : '' }}" @if ($via === 'email') aria-current="page" @endif><i class="fas fa-envelope"></i> Barua pepe</a>
        <a href="/admin/login?via=sms" class="{{ $via === 'sms' ? 'on' : '' }}" @if ($via === 'sms') aria-current="page" @endif><i class="fas fa-comment-sms"></i> SMS</a>
    </nav>

    @if ($via === 'email')
        @if (! $hasPassword)
            <p class="a-note">Nenosiri bado halijawekwa. Ingia kwa <a href="/admin/login?via=sms">SMS</a> mara moja, kisha weka nenosiri kwenye <strong>Nenosiri</strong>.</p>
        @endif
        <form method="post" action="/admin/login/password">@csrf
            <label for="email">Barua pepe</label>
            <input id="email" name="email" type="email" autocomplete="username" value="{{ old('email') }}" required autofocus>
            <label for="password">Nenosiri</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="a-btn wide mt">Ingia</button>
        </form>
    @elseif (! $phone)
        <p>Namba ya mmiliki (HUB_OWNER_PHONE) haijawekwa kwenye seva.</p>
    @else
        <p>Tutatuma code ya tarakimu 6 kwa SMS kwenda <strong>{{ $phone }}</strong>. Kila code inatumia salio la SMS.</p>
        <form method="post" action="/admin/login/send">@csrf
            <button class="a-btn {{ $sent ? 'ghost' : '' }}">{{ $sent ? 'Tuma code nyingine' : 'Tuma code' }}</button>
        </form>
        @if ($sent)
            <form method="post" action="/admin/login/verify" class="mt">@csrf
                <label for="code">Code kutoka SMS</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9 ]*" required autofocus>
                <button class="a-btn">Ingia</button>
            </form>
        @endif
    @endif
</div>
@endsection
