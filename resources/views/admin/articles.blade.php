@extends('admin.layout')
@section('title', 'Blog')
@section('content')
@php $canEdit = \App\Support\Access::can('posts', 'edit'); @endphp
<div class="a-head"><h1>Blog articles</h1>@if ($canEdit)<a class="a-btn sm" href="/admin/articles/new"><i class="fas fa-plus"></i> Write an article</a>@endif</div>
<p class="muted">These show under Articles on <a href="/sw/blog" target="_blank" rel="noopener" data-native>rehospace.com/sw/blog</a>. Social posts show there by themselves, under Posts.</p>
@if (! \App\Models\Setting::enabled('blog'))<div class="a-alert warn">The blog is off. Turn it on at Home, under Switches.</div>@endif
@forelse ($articles as $p)
    <section class="a-card a-row">
        <span>
            <strong>{{ $p->title }}</strong>
            <span class="a-chip {{ $p->status === 'draft' ? 'warn' : ($p->isLive() ? 'ok' : '') }}">{{ $p->status === 'draft' ? 'Draft' : ($p->isLive() ? 'On the blog' : 'Waiting') }}</span><br>
            <small class="muted">{{ $p->code }} · {{ $p->lang === 'sw' ? 'Kiswahili' : 'English' }} · {{ $p->productName() }}@if ($p->publish_at) · {{ $p->publish_at->copy()->setTimezone('Africa/Dar_es_Salaam')->format('d M Y') }}@endif · {{ $clicks[$p->code] ?? 0 }} clicks</small>
        </span>
        <span class="a-actions">
            @if ($p->isLive())<a class="a-link" href="{{ $p->pageUrl() }}" target="_blank" rel="noopener">View</a>@endif
            @if ($canEdit)<a class="a-btn sm ghost" href="/admin/articles/{{ $p->id }}">Edit</a>@endif
        </span>
    </section>
@empty
    <div class="a-card"><p class="muted">No articles yet.</p></div>
@endforelse
@endsection
