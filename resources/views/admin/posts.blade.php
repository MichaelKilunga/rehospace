@extends('admin.layout')
@section('title', 'Machapisho')
@section('content')
@php
    $tz = 'Africa/Dar_es_Salaam';
    $statusWords = ['draft' => ['Imesimamishwa', 'warn'], 'scheduled' => ['Ratibani', ''], 'published' => ['Imetoka', 'ok']];
    $icons = ['facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $tone = fn ($s) => match ($s) { 'posted' => 'ok', 'failed', 'held' => 'bad', 'manual' => 'warn', 'skipped' => 'off', default => '' };
@endphp
<h1>Machapisho <small class="muted">({{ $total }})</small></h1>

<form class="a-card a-filters" method="get" action="/admin/posts">
    <select name="when" aria-label="Lini">
        @foreach (['upcoming' => 'Yanayokuja', 'past' => 'Yaliyopita', 'all' => 'Yote'] as $k => $v)
            <option value="{{ $k }}" @selected($f['when'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="product" aria-label="Bidhaa">
        <option value="">Bidhaa zote</option>
        @foreach (\App\Models\Post::PRODUCTS as $k => $v)
            <option value="{{ $k }}" @selected($f['product'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="slot" aria-label="Muda">
        <option value="">Muda wowote</option>
        @foreach (\App\Http\Controllers\Admin\PostsController::SLOTS as $k => $v)
            <option value="{{ $k }}" @selected($f['slot'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <select name="status" aria-label="Hali">
        <option value="">Hali yoyote</option>
        @foreach (['scheduled' => 'Ratibani', 'draft' => 'Yamesimamishwa', 'published' => 'Yametoka', 'problem' => 'Yenye tatizo'] as $k => $v)
            <option value="{{ $k }}" @selected($f['status'] === $k)>{{ $v }}</option>
        @endforeach
    </select>
    <input name="q" value="{{ $f['q'] }}" placeholder="Tafuta: AS05, daycare, ada..." aria-label="Tafuta">
    <button class="a-btn sm">Chuja</button>
</form>

@if ($times->isNotEmpty())
    <details class="a-card">
        <summary><strong>Badilisha muda wa kundi zima</strong> <small class="muted">— kwa yale ambayo hayajatoka</small></summary>
        <form method="post" action="/admin/posts/move-slot" class="a-inline mt">@csrf
            <label>Yote ya saa
                <select name="from">@foreach ($times as $t => $n)<option value="{{ $t }}">{{ $t }} ({{ $n }})</option>@endforeach</select>
            </label>
            <label>yatoke saa <input type="time" name="to" required></label>
            <button class="a-btn sm">Hamisha</button>
        </form>
        <form method="post" action="/admin/posts/pause-slot" class="a-inline mt">@csrf
            <label>Ya saa
                <select name="time">@foreach ($times as $t => $n)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
            </label>
            <button class="a-btn sm ghost" name="do" value="pause">Simamisha yote</button>
            <button class="a-btn sm ghost" name="do" value="resume">Rudisha yote</button>
        </form>
    </details>
@endif

@forelse ($days as $day => $posts)
    <section class="a-card">
        <h2>{{ $day === 'bila-tarehe' ? 'Bila tarehe' : \Carbon\Carbon::parse($day)->locale('sw')->isoFormat('dddd D MMM YYYY') }}</h2>
        @foreach ($posts as $p)
            @php $counts = $p->targets->countBy('status'); @endphp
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
    <div class="a-card"><p class="muted">Hakuna chapisho linalolingana na uchujaji huu.</p></div>
@endforelse

@if ($pages > 1)
    <nav class="a-pages">
        @for ($i = 1; $i <= $pages; $i++)
            <a href="?{{ http_build_query(array_filter($f + ['page' => $i])) }}" @class(['on' => $i === $page])>{{ $i }}</a>
        @endfor
    </nav>
@endif
<p class="muted small">Rangi za vijiduara: <span class="ok">kijani</span> imepostiwa · <span class="bad">nyekundu</span> imeshindikana · <span class="warn-t">njano</span> posti kwa mkono · kijivu inasubiri au imerukwa.</p>
@endsection
