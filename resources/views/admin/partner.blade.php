@extends('admin.layout')
@section('title', $p->name)
@section('content')
@php $partner = $p->kind === 'partner'; @endphp
<p class="small"><a href="/admin/partners{{ $partner ? '' : '?kind=talent' }}">&larr; {{ $partner ? 'Partners' : 'Talent' }}</a></p>
<div class="a-head"><h1>{{ $p->name }}</h1><span class="a-chip {{ $p->status === 'active' ? 'ok' : 'warn' }}">{{ \App\Models\Professional::STATUSES[$p->status] }}</span></div>
<section class="a-card">
    <p>{{ $p->headline }}{{ $p->city ? ' · '.$p->city : '' }} · <a href="tel:+{{ $p->subscriber->phone }}">+{{ $p->subscriber->phone }}</a></p>
    <p class="small">{{ implode(', ', $p->skillList()) }}</p>
    @if ($p->about)<p class="a-msg">{{ $p->about }}</p>@endif
    @if ($p->portfolio_url)<p class="small"><a href="{{ $p->portfolio_url }}" target="_blank" rel="noopener noreferrer nofollow">{{ $p->portfolio_url }}</a></p>@endif
    @if ($p->references)<p class="a-msg"><strong>References:</strong> {{ $p->references }}</p>@endif
    <p class="muted small">{{ $p->public_ok ? 'Agreed to be shown on the website' : 'Does not want to be shown on the website' }}{{ $p->share_percent ? ' · share '.$p->share_percent.'%' : '' }}
        @if ($p->agreement_text) · <a href="/admin/partners/{{ $p->id }}/agreement" target="_blank" rel="noopener">{{ $p->agreed_at ? 'Signed '.$p->agreed_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') : 'Earlier agreement (replaced, must sign again)' }}</a>@endif</p>
    @if ($p->note)<p class="a-msg">Our note: {{ $p->note }}</p>@endif
</section>
@if ($canEdit)
<section class="a-card"><form method="post" action="/admin/partners/{{ $p->id }}/act">@csrf
    <label for="pn">Our note (they never see it)</label><input id="pn" name="note" maxlength="500" value="{{ $p->note }}">
    @if ($partner && $owner)<label for="psh">Their share of each job, %</label><input id="psh" name="share" type="number" step="0.5" min="1" max="100" value="{{ $p->share_percent }}">
        @if ($p->status === 'active')<p class="muted small">Approving again with a new share means they must accept the agreement again before they get new jobs.</p>@endif @endif
    <div class="a-actions mt" style="flex-wrap:wrap">
        @if ($partner ? $owner : $p->status !== 'active')<button class="a-btn sm" name="do" value="approve">{{ $partner && $p->status === 'active' ? 'Change the share' : 'Approve' }}</button>@endif
        @if (in_array($p->status, ['applied', 'approved'], true))<button class="a-btn sm ghost" name="do" value="decline">Decline</button>@endif
        @if ($p->status === 'active')<button class="a-btn sm ghost" name="do" value="pause">Pause</button>@endif
        @if ($p->status === 'paused')<button class="a-btn sm ghost" name="do" value="resume">Make active again</button>@endif
    </div>
    @if ($partner && ! $owner && $p->status === 'applied')<p class="muted small">Only the owner approves partners, because it sets their share.</p>@endif
</form></section>
@endif
@if ($partner)
    @include('admin.earnings', ['type' => 'partner', 'personId' => $p->id])
    <section class="a-card"><h2>Jobs</h2>@forelse ($jobs as $o)<p><a href="/admin/orders/{{ $o->id }}">{{ $o->title }}</a> <span class="muted small">{{ \App\Models\ClientOrder::STATUSES[$o->status] }}</span></p>@empty<p class="muted">No jobs yet. Choose this partner when you make an order.</p>@endforelse</section>
@endif
@endsection
