@extends('admin.layout')
@section('title', $post->code)
@section('content')
@php $canToday = \App\Support\Access::can('today', 'edit'); @endphp
@php $canPosts = \App\Support\Access::can('posts', 'edit'); @endphp
@php
    $icons = ['facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $words = ['pending' => 'Waiting', 'posting' => 'Posting', 'posted' => 'Posted', 'manual' => 'Post by hand',
        'held' => 'Held', 'failed' => 'Failed', 'skipped' => 'Skipped'];
    $items = collect($post->media ?? []);
    $video = $items->firstWhere('kind', 'video');
    $shown = $post->mediaFor('instagram');
    $video = ($shown['kind'] ?? '') === 'video' ? $shown : $video;
    $editable = $post->status !== 'published';
@endphp
<p><a class="a-link small" href="/admin/posts"><i class="fas fa-arrow-left"></i> All posts</a></p>
<h1>{{ $post->code }} · {{ $post->title }}</h1>

<section class="a-card">
    <div class="a-preview-wrap">
        @if ($video)
            <video class="a-preview" src="/media/{{ $video['path'] }}" @if ($post->cover) poster="/media/{{ $post->cover }}" @endif controls playsinline preload="none"></video>
        @elseif ($post->cover)
            <img class="a-preview img" src="/media/{{ $post->cover }}" alt="">
        @endif
    </div>
    <p class="muted small mt">
        {{ $post->productName() }} ·
        @if ($post->status === 'published') <span class="ok">Published {{ $post->published_at?->timezone('Africa/Dar_es_Salaam')->format('D d M, H:i') }}</span>
        @elseif ($post->status === 'draft') <span class="warn-t">Paused</span>
        @else Goes out {{ $at?->format('D d M, H:i') }} @endif
        · <a href="{{ $post->shareUrl() }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $post->shareUrl()) }}</a>
    </p>
    <div class="a-actions wrap">
        @if (! $canPosts)
        @elseif ($post->status === 'scheduled')
            <form method="post" action="/admin/posts/{{ $post->id }}/pause">@csrf<button class="a-btn sm ghost"><i class="fas fa-pause"></i> Pause</button></form>
        @elseif ($post->status === 'draft')
            <form method="post" action="/admin/posts/{{ $post->id }}/resume">@csrf<button class="a-btn sm ghost"><i class="fas fa-play"></i> Resume</button></form>
        @endif
        @if ($editable && $canPosts)
            <form method="post" action="/admin/posts/{{ $post->id }}/publish-now" data-confirm="Publish {{ $post->code }} now on every platform?">@csrf<button class="a-btn sm"><i class="fas fa-paper-plane"></i> Publish now</button></form>
        @endif
    </div>
</section>

<div class="a-stats">
    <div class="a-stat"><strong>{{ $clicks->sum() }}</strong><span>Clicks</span></div>
    <div class="a-stat"><strong>{{ $downloads }}</strong><span>Downloads</span></div>
    <div class="a-stat"><strong>{{ $installs }}</strong><span>Installs</span></div>
    <div class="a-stat"><strong>{{ $bought }}</strong><span>Licences bought</span></div>
</div>
@if ($clicks->isNotEmpty())
    <p class="muted small">Clicks by platform: @foreach ($clicks as $pf => $n){{ ucfirst($pf ?: 'no platform') }} {{ $n }}@if (! $loop->last) · @endif @endforeach</p>
@endif

<section class="a-card">
    <h2>Platforms</h2>
    @foreach ($post->targets as $t)
        <div class="a-target">
            <div class="a-row">
                <span><i class="{{ $icons[$t->platform] ?? 'fas fa-share' }}"></i> {{ ucfirst($t->platform) }}
                    <small class="{{ in_array($t->status, ['failed', 'held'], true) ? 'bad' : ($t->status === 'posted' ? 'ok' : 'muted') }}">
                        {{ $words[$t->status] ?? $t->status }}{{ $t->posted_at ? ' '.$t->posted_at->timezone('Africa/Dar_es_Salaam')->format('d M H:i') : '' }}{{ $t->attempts ? ' · '.$t->attempts.' tries' : '' }}{{ $t->error ? ': '.$t->error : '' }}
                    </small></span>
                <span class="a-actions">
                    @if ($t->permalink)<a href="{{ $t->permalink }}" target="_blank" rel="noopener" class="a-link">View</a>@endif
                    @if ($canToday && $t->canRetry())
                        <form method="post" action="/admin/targets/{{ $t->id }}/retry">@csrf<button class="a-btn sm ghost">Try now</button></form>
                    @endif
                    @if ($canToday && in_array($t->status, ['manual', 'failed', 'held'], true))
                        <form method="post" action="/admin/targets/{{ $t->id }}/done">@csrf<button class="a-btn sm ghost">I posted it</button></form>
                    @endif
                    @if (! $canPosts)
                    @elseif (in_array($t->status, ['pending', 'manual', 'failed', 'held'], true))
                        <form method="post" action="/admin/targets/{{ $t->id }}/skip">@csrf<button class="a-link small">Skip</button></form>
                    @elseif ($t->status === 'skipped')
                        <form method="post" action="/admin/targets/{{ $t->id }}/unskip">@csrf<button class="a-link small">Restore</button></form>
                    @endif
                </span>
            </div>
            <details class="a-more">
                <summary class="small">{{ ucfirst($t->platform) }} caption{{ $t->caption ? ' (custom)' : '' }}</summary>
                @if ($m = $media[$t->id])
                    <a class="a-btn sm ghost" href="{{ $m['url'] }}" download>{{ $m['kind'] === 'video' ? 'Download video' : 'Download image' }}</a>
                @endif
                <button type="button" class="a-btn sm ghost" data-copy="cap-{{ $t->id }}">Copy</button>
                <textarea id="cap-{{ $t->id }}" readonly rows="4" class="mt">{{ $captions[$t->id] }}</textarea>
                @if ($canPosts && $t->status !== 'posted')
                    <form method="post" action="/admin/targets/{{ $t->id }}/caption">@csrf
                        <label for="tc-{{ $t->id }}" class="small">Custom caption for {{ ucfirst($t->platform) }} (leave empty to use the post caption)</label>
                        <textarea id="tc-{{ $t->id }}" name="caption" rows="4">{{ $t->caption }}</textarea>
                        <button class="a-btn sm">Save</button>
                    </form>
                @endif
            </details>
        </div>
    @endforeach
</section>

@if ($editable && $canPosts && ($songs = \App\Models\MusicTrack::where('active', true)->get())->isNotEmpty())
    <form class="a-card" method="post" action="/admin/posts/{{ $post->id }}/music">@csrf
        <label for="music">Music</label>
        <select id="music" name="music">
            <option value="">Choose for me</option>
            <option value="none" @selected($post->music === 'none')>No music</option>
            @foreach ($songs as $s)<option value="{{ $s->id }}" @selected($post->music === (string) $s->id)>{{ $s->name() }}</option>@endforeach
        </select>
        <button class="a-btn sm">Save</button>
    </form>
@endif
@if ($yt = \App\Support\YouTube::id($post->youtube_url))
    <section class="a-card"><h2>YouTube</h2><a href="{{ \App\Support\YouTube::watch($yt) }}" target="_blank" rel="noopener"><img src="{{ \App\Support\YouTube::picture($yt) }}" width="320" height="240" alt="" style="max-width:100%;height:auto;border-radius:12px"></a></section>
@endif
@if (! $editable && $canPosts)
    <form class="a-card" method="post" action="/admin/posts/{{ $post->id }}/youtube">@csrf
        <label for="yt-after">YouTube link for the share page</label>
        <input id="yt-after" name="youtube_url" inputmode="url" value="{{ $post->youtube_url }}" placeholder="https://youtu.be/...">
        <button class="a-btn sm">Save</button>
    </form>
@endif
@if ($editable && $canPosts)
    <form class="a-card" method="post" action="/admin/posts/{{ $post->id }}">@csrf
        <h2>Edit</h2>
        <div class="a-two">
            <div><label for="date">Date</label><input type="date" id="date" name="date" value="{{ old('date', $at?->format('Y-m-d')) }}" required></div>
            <div><label for="time">Time (East Africa)</label><input type="time" id="time" name="time" value="{{ old('time', $at?->format('H:i')) }}" required></div>
        </div>
        <label for="title">Title</label>
        <input id="title" name="title" value="{{ old('title', $post->title) }}" maxlength="255" required>
        <label for="caption">Caption</label>
        <textarea id="caption" name="caption" rows="12" required>{{ old('caption', $post->caption) }}</textarea>
        <label for="cta">Where the button leads</label>
        <select id="cta" name="cta">
            @foreach ($ctas as $k => $label)<option value="{{ $k }}" @selected(old('cta', $post->cta) === $k)>{{ $label }}</option>@endforeach
        </select>
        <label for="cta_url">Link (only for "Open")</label>
        <input id="cta_url" name="cta_url" type="url" value="{{ old('cta_url', $post->cta_url) }}" placeholder="https://...">
        <label for="youtube_url">YouTube link (optional)</label>
        <input id="youtube_url" name="youtube_url" inputmode="url" value="{{ old('youtube_url', $post->youtube_url) }}" placeholder="https://youtu.be/...">
        <p class="muted small">The share page plays it. When the post has no video file, Facebook and LinkedIn get the YouTube link, Instagram and Pinterest the picture.</p>
        <button class="a-btn wide">Save changes</button>
    </form>
@endif
@endsection

