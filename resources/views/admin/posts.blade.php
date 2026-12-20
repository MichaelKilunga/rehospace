@extends('admin.layout')
@section('title', 'Posts')
@section('wide', '1')
@section('content')
@php
    $tz = 'Africa/Dar_es_Salaam';
    $statusWords = ['draft' => ['Paused', 'warn'], 'scheduled' => ['Scheduled', ''], 'published' => ['Published', 'ok']];
    $icons = ['facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $tone = fn ($s) => match ($s) { 'posted' => 'ok', 'failed', 'held' => 'bad', 'manual' => 'warn', 'skipped' => 'off', default => '' };
@endphp
<div class="a-head"><h1>Posts <small class="muted">({{ $total }})</small></h1>@if (\App\Support\Access::can('posts', 'edit'))<a class="a-btn sm" href="/admin/posts/new"><i class="fas fa-plus"></i> New post</a>@endif</div>

<form class="a-card a-filters" method="get" action="/admin/posts">
    <select name="when" aria-label="When">
        @foreach (['upcoming' => 'Upcoming', 'past' => 'Past', 'all' => 'All'] as $k => $v)
            <option value="{{ $k }}" @selected($f['when'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="product" aria-label="Product">
        <option value="">All products</option>
        @foreach (\App\Models\Post::PRODUCTS as $k => $v)
            <option value="{{ $k }}" @selected($f['product'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="slot" aria-label="Time of day">
        <option value="">Any time</option>
        @foreach (\App\Http\Controllers\Admin\PostsController::SLOTS as $k => $v)
            <option value="{{ $k }}" @selected($f['slot'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="status" aria-label="Status">
        <option value="">Any status</option>
        @foreach (['scheduled' => 'Scheduled', 'draft' => 'Paused', 'published' => 'Published', 'problem' => 'With a problem'] as $k => $v)
            <option value="{{ $k }}" @selected($f['status'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <input name="q" value="{{ $f['q'] }}" placeholder="Search: AS05, daycare, fees..." aria-label="Search">
    <button class="a-btn sm">Filter</button>
</form>

@if ($times->isNotEmpty() && \App\Support\Access::can('posts', 'edit'))
    <details class="a-card">
        <summary><strong>Change a whole time slot</strong> <small class="muted">— posts not yet published</small></summary>
        <form method="post" action="/admin/posts/move-slot" class="a-inline mt">@csrf
            <label>All posts at
                <select name="from">@foreach ($times as $t => $n)<option value="{{ $t }}">{{ $t }} ({{ $n }})</option>@endforeach</select>
            </label>
            <label>go out at <input type="time" name="to" required></label>
            <button class="a-btn sm">Move</button>
        </form>
        <form method="post" action="/admin/posts/pause-slot" class="a-inline mt">@csrf
            <label>Posts at
                <select name="time">@foreach ($times as $t => $n)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
            </label>
            <button class="a-btn sm ghost" name="do" value="pause">Pause all</button>
            <button class="a-btn sm ghost" name="do" value="resume">Resume all</button>
        </form>
    </details>
@endif

@forelse ($days as $day => $posts)
    <section class="a-card">
        <h2>{{ $day === 'no-date' ? 'No date' : \Carbon\Carbon::parse($day)->format('l j M Y') }}</h2>
        @foreach ($posts as $p)
            <a class="a-post" href="/admin/posts/{{ $p->id }}">
                @if ($p->cover)<img src="/media/{{ $p->cover }}" alt="" loading="lazy" width="56" height="56">@else<span class="a-thumb"></span>@endif
                <span class="a-post-body">
                    <span class="a-post-top"><strong>{{ $p->publish_at?->timezone($tz)->format('H:i') }}</strong> {{ $p->code }}
                        <span class="a-chip {{ $statusWords[$p->status][1] ?? '' }}">{{ $statusWords[$p->status][0] ?? $p->status }}</span>
                        @if (collect($p->media)->contains('kind', 'video'))<i class="fas fa-video muted" title="Video"></i>@endif
                    </span>
                    <span class="a-post-title">{{ $p->title }}</span>
                    <span class="a-post-meta muted">
                        {{ $p->productName() }}
                        @if ($n = $clicks[$p->code] ?? 0) · <i class="fas fa-arrow-pointer"></i> {{ $n }}@endif
                        @foreach ($p->targets as $t)
                            <i class="{{ $icons[$t->platform] ?? 'fas fa-share' }} a-dot {{ $tone($t->status) }}" title="{{ ucfirst($t->platform) }}: {{ $t->status }}"></i>
                        @endforeach
                    </span>
                </span>
            </a>
        @endforeach
    </section>
@empty
    <div class="a-card"><p class="muted">No posts match these filters.</p></div>
@endforelse

@if ($pages > 1)
    <nav class="a-pages">
        @for ($i = 1; $i <= $pages; $i++)
            <a href="?{{ http_build_query(array_filter($f + ['page' => $i])) }}" @class(['on' => $i === $page])>{{ $i }}</a>
        @endfor
    </nav>
@endif
<p class="muted small">Platform icons: <span class="ok">green</span> posted · <span class="bad">red</span> failed or held · <span class="warn-t">yellow</span> post by hand · grey waiting or skipped.</p>
@endsection
