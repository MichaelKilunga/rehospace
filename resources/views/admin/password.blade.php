@extends('admin.layout')
@section('title', 'Nenosiri')
@section('content')
<div class="a-card a-narrow">
    <h1>{{ $hasPassword ? 'Badilisha nenosiri' : 'Weka nenosiri' }}</h1>
    <p>Utaingia kwa <strong>{{ $email }}</strong> na nenosiri hili, bila kutumia SMS.</p>
    <form method="post" action="/admin/password">@csrf
        @if ($hasPassword)
            <label for="current">Nenosiri la sasa</label>
            <input id="current" name="current" type="password" autocomplete="current-password" required>
        @endif
        <label for="password">Nenosiri jipya (herufi 10 au zaidi)</label>
        <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required>
        <label for="password_confirmation">Andika tena nenosiri jipya</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required>
        <button class="a-btn wide mt">Hifadhi</button>
    </form>
</div>
@endsection
