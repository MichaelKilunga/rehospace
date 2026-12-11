@extends('admin.layout')
@section('title', 'Wateja')
@section('content')
<div class="a-head"><h1>Wateja</h1><a class="a-btn sm ghost" href="/admin/leads.csv?{{ http_build_query(request()->only('status', 'source', 'product', 'q')) }}"><i class="fas fa-file-csv"></i> Pakua CSV</a></div>

<nav class="a-pills">
    <a href="/admin/leads" @class(['on' => ! request('status')])>Wote {{ $counts->sum() }}</a>
    @foreach ($statuses as $k => $v)
        <a href="/admin/leads?status={{ $k }}" @class(['on' => request('status') === $k])>{{ $v }} {{ $counts[$k] ?? 0 }}</a>
    @endforeach
</nav>

<form class="a-card a-filters" method="get" action="/admin/leads">
    @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <select name="source" aria-label="Chanzo">
        <option value="">Chanzo chochote</option>
        @foreach ($sources as $s)<option value="{{ $s }}" @selected(request('source') === $s)>{{ $s }}</option>@endforeach
    </select>
    <select name="product" aria-label="Bidhaa">
        <option value="">Bidhaa zote</option>
        @foreach ($products as $p)<option value="{{ $p }}" @selected(request('product') === $p)>{{ $p }}</option>@endforeach
    </select>
    <input name="q" value="{{ request('q') }}" placeholder="Jina, biashara, simu, chapisho" aria-label="Tafuta">
    <button class="a-btn sm">Chuja</button>
</form>

@forelse ($leads as $l)
    <section class="a-card a-lead">
        <div class="a-head">
            <strong>{{ $l->business ?: $l->name ?: 'Bila jina' }}</strong>
            <span class="a-chip {{ ['won' => 'ok', 'lost' => 'off', 'new' => 'warn'][$l->status] ?? '' }}">{{ $statuses[$l->status] ?? $l->status }}</span>
        </div>
        <p class="muted small">
            {{ $l->name && $l->business ? $l->name.' · ' : '' }}{{ $l->source }}{{ $l->product ? ' · '.$l->product : '' }}{{ $l->ref ? ' · kutoka '.$l->ref : '' }}
            · {{ $l->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }}
        </p>
        @if ($l->message)<p class="a-msg">{{ $l->message }}</p>@endif
        <div class="a-actions wrap">
            @if ($l->phone)
                <a class="a-btn sm" href="tel:+{{ $l->phone }}"><i class="fas fa-phone"></i> Piga</a>
                <a class="a-btn sm ghost" href="https://wa.me/{{ $l->phone }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>
            @endif
            <form method="post" action="/admin/leads/{{ $l->id }}" class="a-actions wrap">@csrf
                @foreach ($statuses as $k => $v)
                    @if ($k !== $l->status)<button class="a-link small" name="status" value="{{ $k }}">{{ $v }}</button>@endif
                @endforeach
            </form>
        </div>
        <details class="a-more">
            <summary class="small">Maelezo yangu{{ $l->notes ? ' ✓' : '' }}</summary>
            <form method="post" action="/admin/leads/{{ $l->id }}">@csrf
                <textarea name="notes" rows="3" maxlength="2000" aria-label="Maelezo yangu">{{ $l->notes }}</textarea>
                <button class="a-btn sm">Hifadhi</button>
            </form>
        </details>
    </section>
@empty
    <div class="a-card"><p class="muted">Hakuna mteja kwenye orodha hii.</p></div>
@endforelse
{{ $leads->links('admin.pages') }}
@endsection
