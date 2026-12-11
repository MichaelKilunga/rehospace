@extends('admin.layout')
@section('title', 'Choose a Page')
@section('content')
<div class="a-card a-narrow">
    <h1><i class="fab fa-facebook"></i> Choose a Page</h1>
    <p>Posts will go to this Page and the Instagram account linked to it.</p>
    @foreach ($pages as $p)
        <form method="post" action="/admin/connect/meta/pages" class="a-row">@csrf
            <input type="hidden" name="page" value="{{ $p['id'] }}">
            <span><strong>{{ $p['name'] }}</strong>
                <small class="muted">{{ isset($p['instagram_business_account']) ? 'Instagram: @'.($p['instagram_business_account']['username'] ?? '') : 'No Instagram linked' }}</small></span>
            <button class="a-btn sm">Choose</button>
        </form>
    @endforeach
</div>
@endsection
