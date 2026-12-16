@extends('admin.layout')
@section('title', 'Videos')
@section('content')
@php $canEdit = \App\Support\Access::can('posts', 'edit'); @endphp
<div class="a-head"><h1>Videos</h1><a class="a-btn sm ghost" href="/sw/videos" target="_blank" rel="noopener" data-native><i class="fas fa-arrow-up-right-from-square"></i> See the page</a></div>
<p class="muted">Read the script, record with your phone, upload to YouTube, then paste the link here. The video shows on rehospace.com/videos at once.</p>
@if (! $on)<div class="a-alert warn">The videos page is off. Turn it on at Home, under Switches.</div>@endif

<h2>To record <span class="a-chip warn">{{ $waiting->count() }}</span></h2>
@forelse ($waiting as $v)
    <section class="a-card">
        <div class="a-head"><strong>{{ $v->code }} · {{ $v->title }}</strong><span class="a-chip">{{ $products[$v->product] ?? $v->product }}</span></div>
        @if ($v->script)<details class="a-more"><summary>Script</summary><pre id="vs-{{ $v->id }}" style="white-space:pre-wrap;font:inherit">{{ $v->script }}</pre></details>@endif
        @if ($canEdit)
            <form method="post" action="/admin/videos/{{ $v->id }}">@csrf
                @foreach (['title', 'summary', 'product', 'script'] as $f)<input type="hidden" name="{{ $f }}" value="{{ $v->$f }}">@endforeach
                <label for="vu-{{ $v->id }}">YouTube link</label>
                <input id="vu-{{ $v->id }}" name="youtube_url" inputmode="url" placeholder="https://youtu.be/..." required>
                <button class="a-btn sm">Put it on the website</button>
            </form>
            @include('admin.video-edit')
        @endif
    </section>
@empty
    <div class="a-card"><p class="muted">Nothing waiting to be recorded.</p></div>
@endforelse

<h2>On the website <span class="a-chip ok">{{ $done->count() }}</span></h2>
@forelse ($done as $v)
    <section class="a-card">
        <div class="a-row"><span><img src="{{ \App\Support\YouTube::picture($v->youtubeId()) }}" width="96" height="72" alt="" loading="lazy" style="border-radius:8px;vertical-align:middle;margin-right:.6rem">{{ $v->title }}</span>
            <a class="a-link" href="{{ $v->youtube_url }}" target="_blank" rel="noopener">View</a></div>
        @if ($canEdit)@include('admin.video-edit')@endif
    </section>
@empty
    <div class="a-card"><p class="muted">No videos yet.</p></div>
@endforelse

@if ($canEdit)
    <details class="a-card"><summary><strong>Add a video</strong></summary>
        <form method="post" action="/admin/videos">@csrf
            @include('admin.video-fields', ['v' => null])
            <button class="a-btn">Save</button>
        </form>
    </details>
@endif
@endsection
