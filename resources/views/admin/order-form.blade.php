@extends('admin.layout')
@section('title', $o->exists ? $o->number() : 'New order')
@section('content')
<p class="small"><a href="{{ $o->exists ? '/admin/orders/'.$o->id : '/admin/orders' }}">&larr; {{ $o->exists ? $o->number() : 'Client orders' }}</a></p>
<h1>{{ $o->exists ? 'Change '.$o->number() : 'New order' }}</h1>
@foreach ($errors->all() as $e)<p class="a-err">{{ $e }}</p>@endforeach
<form method="post" action="{{ $o->exists ? '/admin/orders/'.$o->id.'/edit' : '/admin/orders' }}" class="a-card">@csrf
    <input type="hidden" name="lead_id" value="{{ old('lead_id', $o->lead_id) }}">
    <label for="o-k">What is it?</label>
    <select id="o-k" name="kind">@foreach (\App\Models\ClientOrder::KINDS as $k => $l)<option value="{{ $k }}" @selected(old('kind', $o->kind) === $k)>{{ $l[1] }}</option>@endforeach</select>
    <label for="o-t">Title (the client sees it)</label><input id="o-t" name="title" maxlength="160" value="{{ old('title', $o->title) }}" required>
    <label for="o-d">Details (the client sees them)</label><textarea id="o-d" name="details" rows="5" maxlength="3000">{{ old('details', $o->details) }}</textarea>
    <label for="o-a">Amount, TZS</label><input id="o-a" name="amount_tzs" type="number" min="500" value="{{ old('amount_tzs', $o->amount_tzs) }}" required>
    <label for="o-n">Client</label><input id="o-n" name="client_name" maxlength="120" value="{{ old('client_name', $o->client_name) }}" required>
    <label for="o-p">Phone</label><input id="o-p" name="phone" type="tel" maxlength="20" value="{{ old('phone', $o->phone) }}" required>
    <label for="o-l">Language of the SMS and the page</label>
    <select id="o-l" name="lang"><option value="sw" @selected(old('lang', $o->lang) === 'sw')>Kiswahili</option><option value="en" @selected(old('lang', $o->lang) === 'en')>English</option></select>
    <label for="o-kit">Kit (hardware kits only; stock goes down when paid)</label>
    <select id="o-kit" name="kit_id"><option value="">None</option>@foreach ($kits as $k)<option value="{{ $k->id }}" @selected((int) old('kit_id', $o->kit_id) === $k->id)>{{ $k->title_en }} ({{ \App\Models\StoreProduct::money($k->price_tzs) }})</option>@endforeach</select>
    <label for="o-r">Support contracts: renew every how many months? (empty: once only)</label><input id="o-r" name="renew_months" type="number" min="1" max="24" value="{{ old('renew_months', $o->renew_months) }}">
    <p class="muted small">Two weeks before it ends, the client gets the next payment link by SMS.</p>
    <label for="o-ag">Agent who brought the client</label>
    <select id="o-ag" name="hub_agent_id"><option value="">No agent</option>@foreach ($agents as $a)<option value="{{ $a->id }}" @selected((int) old('hub_agent_id', $o->hub_agent_id) === $a->id)>{{ $a->code }} {{ $a->name() }}</option>@endforeach</select>
    <label for="o-pa">Partner who does the work (their share is owed once the client has paid and you mark it delivered)</label>
    <select id="o-pa" name="partner_id"><option value="">Our own team</option>@foreach ($partners as $p)<option value="{{ $p->id }}" @selected((int) old('partner_id', $o->partner_id) === $p->id)>{{ $p->name }} ({{ $p->share_percent }}%)</option>@endforeach</select>
    <label for="o-no">Our note (the client never sees it)</label><input id="o-no" name="note" maxlength="500" value="{{ old('note', $o->note) }}">
    <button class="a-btn mt">Save draft</button>
</form>
@endsection
