@extends('admin.layout')
@section('title', 'Ingia')
@section('content')
<div class="a-card a-narrow">
    <h1>Ingia</h1>
    @if (! $phone)
        <p>Namba ya mmiliki (HUB_OWNER_PHONE) haijawekwa kwenye seva.</p>
    @else
        <p>Tutatuma code ya tarakimu 6 kwa SMS kwenda <strong>{{ $phone }}</strong>.</p>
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
