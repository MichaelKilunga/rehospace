@extends('admin.layout')
@section('title', 'Leads')
@section('content')
@php $canLeads = \App\Support\Access::can('leads', 'edit'); @endphp
<div class="a-head"><h1>Leads</h1>@if ($canLeads)<a class="a-btn sm ghost" href="/admin/leads.csv?{{ http_build_query(request()->only('status', 'source', 'product', 'country', 'q')) }}"><i class="fas fa-file-csv"></i> Download CSV</a>@endif</div>

<nav class="a-pills">
    <a href="/admin/leads" @class(['on' => ! request('status')])>All {{ $counts->sum() }}</a>
    @foreach ($statuses as $k => $v)
        <a href="/admin/leads?status={{ $k }}" @class(['on' => request('status') === $k])>{{ $v }} {{ $counts[$k] ?? 0 }}</a>
    @endforeach
</nav>

<form class="a-card a-filters" method="get" action="/admin/leads">
    @if (request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <select name="source" aria-label="Source">
        <option value="">Any source</option>
        @foreach ($sources as $s)<option value="{{ $s }}" @selected(request('source') === $s)>{{ $s }}</option>@endforeach
    </select>
    <select name="product" aria-label="Product">
        <option value="">All products</option>
        @foreach ($products as $p)<option value="{{ $p }}" @selected(request('product') === $p)>{{ $p }}</option>@endforeach
    </select>
    @if ($countries->count() > 1)
    <select name="country" aria-label="Country">
        <option value="">All countries</option>
        @foreach ($countries as $c => $n)<option value="{{ $c }}" @selected(request('country') === $c)>{{ \App\Support\Phone::COUNTRIES[$c][0] ?? $c }} ({{ $n }})</option>@endforeach
    </select>
    @endif
    <input name="q" value="{{ request('q') }}" placeholder="Name, business, phone, post code" aria-label="Search">
    <button class="a-btn sm">Filter</button>
</form>

@forelse ($leads as $l)
    <section class="a-card a-lead">
        <div class="a-head">
            <strong>{{ $l->business ?: $l->name ?: 'No name' }}</strong>
            <span class="a-chip {{ ['won' => 'ok', 'lost' => 'off', 'new' => 'warn'][$l->status] ?? '' }}">{{ $statuses[$l->status] ?? $l->status }}</span>
        </div>
        <p class="muted small">
            {{ $l->name && $l->business ? $l->name.' · ' : '' }}{{ $l->source }}{{ $l->product ? ' · '.$l->product : '' }}{{ $l->ref ? ' · from '.$l->ref : '' }}
            · {{ $l->created_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }}{{ $l->country && $l->country !== 'TZ' ? ' · '.(\App\Support\Phone::COUNTRIES[$l->country][0] ?? $l->country) : '' }}
            @if ($l->status === 'new' && $l->call_by?->isPast()) · <strong class="bad">waiting since {{ $l->created_at->diffForHumans() }}</strong>@endif
            @if ($l->followups_sent) · {{ $l->followups_sent }} follow-up SMS sent @endif
        </p>
        @if ($l->message)<p class="a-msg">{{ $l->message }}</p>@endif
        <div class="a-actions wrap">
            @if ($l->phone)
                <a class="a-btn sm" href="tel:+{{ $l->phone }}"><i class="fas fa-phone"></i> Call</a>
                <a class="a-btn sm ghost" href="{{ $l->whatsapp() }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>
            @endif
            @if (\App\Support\Access::can('orders', 'edit'))<a class="a-btn sm ghost" href="/admin/orders/new?lead={{ $l->id }}">Make an order</a>@endif
            @if ($canLeads)
            <form method="post" action="/admin/leads/{{ $l->id }}" class="a-actions wrap">@csrf
                @foreach ($statuses as $k => $v)
                    @if ($k !== $l->status)<button class="a-link small" name="status" value="{{ $k }}">{{ $v }}</button>@endif
                @endforeach
            </form>
            @endif
        </div>
        @if ($canLeads)
        <details class="a-more">
            <summary class="small">My notes{{ $l->notes ? ' ✓' : '' }}</summary>
            <form method="post" action="/admin/leads/{{ $l->id }}">@csrf
                <textarea name="notes" rows="3" maxlength="2000" aria-label="My notes">{{ $l->notes }}</textarea>
                <button class="a-btn sm">Save</button>
            </form>
        </details>
        @endif
    </section>
@empty
    <div class="a-card"><p class="muted">No leads in this list.</p></div>
@endforelse
{{ $leads->links('admin.pages') }}
@endsection
