@extends('admin.layout')

@section('title', 'Google Business Profile')

@section('content')
<section class="a-card">
    <h2><i class="fab fa-google"></i> Choose your business</h2>
    <p class="muted">Scheduled posts will also go to this business on Google (Search and Maps), with a "Learn more" button. Phone numbers are taken out of the text, because Google refuses posts that contain them.</p>
    @if (empty($locations))
        <p>This Google account manages no business profile. Sign in with the Google account that owns RehoSpace's profile: <a class="a-link" href="/admin/connect/google">Connect again</a>.</p>
    @else
        <form method="post" action="/admin/connect/google/business">
            @csrf
            @foreach ($locations as $l)
                <label class="a-check" style="display:block;margin:.4rem 0">
                    <input type="radio" name="location" value="{{ $l['location'] }}" @checked($current === $l['location'] || (count($locations) === 1 && ! $current))>
                    <strong>{{ $l['title'] }}</strong>@if ($l['address']) <small class="muted">· {{ $l['address'] }}</small>@endif
                </label>
            @endforeach
            <button class="a-btn">Use this business</button>
        </form>
    @endif
</section>
@endsection
