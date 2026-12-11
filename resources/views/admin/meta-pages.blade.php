@extends('admin.layout')
@section('title', 'Chagua Page')
@section('content')
<div class="a-card a-narrow">
    <h1><i class="fab fa-facebook"></i> Chagua Page</h1>
    <p>Tutaposti kwenye Page hii na Instagram iliyounganishwa nayo.</p>
    @foreach ($pages as $p)
        <form method="post" action="/admin/connect/meta/pages" class="a-row">@csrf
            <input type="hidden" name="page" value="{{ $p['id'] }}">
            <span><strong>{{ $p['name'] }}</strong>
                <small class="muted">{{ isset($p['instagram_business_account']) ? 'Instagram: @'.($p['instagram_business_account']['username'] ?? '') : 'Hakuna Instagram' }}</small></span>
            <button class="a-btn sm">Chagua</button>
        </form>
    @endforeach
</div>
@endsection
