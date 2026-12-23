@extends('admin.layout')
@section('title', 'New post')
@section('content')
@php
    $icons = ['google' => 'fab fa-google', 'facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $picked = old('platforms', ['facebook', 'instagram', 'linkedin', 'google']);
@endphp
<p class="small"><a class="a-link" href="/admin/posts">&larr; All posts</a></p>
<h1>New post</h1>
@if ($errors->any())<div class="a-alert bad">{{ $errors->first() }}</div>@endif
<form method="post" action="/admin/posts/new" class="a-card" enctype="multipart/form-data">@csrf
    <label for="np-pic">Picture (JPG, PNG or WebP, up to 10 MB)</label>
    <input id="np-pic" name="picture" type="file" accept="image/jpeg,image/png,image/webp">
    <label for="np-vid">or a video (MP4, up to 60 MB)</label>
    <input id="np-vid" name="video" type="file" accept="video/mp4,video/quicktime">
    <p class="muted small">With a video, Facebook and Instagram get it as a Reel, with our music if the video is silent. Pinterest gets the picture.</p>

    <label for="np-cap">Caption</label>
    <textarea id="np-cap" name="caption" rows="9" maxlength="2200" required spellcheck="true">{{ old('caption') }}</textarea>
    <p class="muted small"><span id="np-n">0</span> / 2200. Instagram shows the first two lines before "more".</p>

    <fieldset class="mt"><legend>Where</legend>
        @foreach ($platforms as $p)
            <label class="a-check"><input type="checkbox" name="platforms[]" value="{{ $p }}" @checked(in_array($p, $picked, true))> <i class="{{ $icons[$p] ?? 'fas fa-share' }}"></i> {{ ucfirst($p) }}@if (in_array($p, $hand, true)) <small class="muted">(by hand: you get it on Today)</small>@endif</label>
        @endforeach
    </fieldset>

    <fieldset class="mt"><legend>When</legend>
        <label class="a-check"><input type="radio" name="when" value="now" @checked(old('when', 'now') === 'now')> Now</label>
        <label class="a-check"><input type="radio" name="when" value="later" @checked(old('when') === 'later')> On</label>
        <input name="publish_at" type="datetime-local" value="{{ old('publish_at') }}" aria-label="Date and time (Tanzania)">
        <label class="a-check"><input type="radio" name="when" value="draft" @checked(old('when') === 'draft')> Keep it paused for now</label>
    </fieldset>

    <details class="a-more mt"><summary>More: product, language, button, YouTube</summary>
        <label for="np-title">Title for our website (optional, else the first line)</label><input id="np-title" name="title" maxlength="160" value="{{ old('title') }}">
        <div class="a-two">
            <div><label for="np-prod">About</label><select id="np-prod" name="product">@foreach (\App\Models\Post::PRODUCTS as $k => $v)<option value="{{ $k }}" @selected(old('product', 'rehospace') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div><label for="np-lang">Language</label><select id="np-lang" name="lang"><option value="sw" @selected(old('lang', 'sw') === 'sw')>Kiswahili</option><option value="en" @selected(old('lang') === 'en')>English</option></select></div>
        </div>
        <label for="np-cta">Where the button on our share page leads</label>
        <select id="np-cta" name="cta">@foreach ($ctas as $k => $label)<option value="{{ $k }}" @selected(old('cta', 'whatsapp') === $k)>{{ $label }}</option>@endforeach</select>
        <label for="np-ctau">Link (only for "Open")</label><input id="np-ctau" name="cta_url" type="url" value="{{ old('cta_url') }}" placeholder="https://...">
        <label for="np-yt">YouTube link</label><input id="np-yt" name="youtube_url" inputmode="url" value="{{ old('youtube_url') }}" placeholder="https://youtu.be/...">
    </details>
    <button class="a-btn wide mt">Post</button>
</form>
<script>
(() => { const t = document.getElementById('np-cap'), n = document.getElementById('np-n'); const f = () => n.textContent = t.value.length; t.addEventListener('input', f); f(); })();
</script>
@endsection
