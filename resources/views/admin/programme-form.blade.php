@extends('admin.layout')
@section('title', $p->exists ? $p->title_en : 'New programme')
@section('content')
<p class="small"><a href="{{ $p->exists ? '/admin/programmes/'.$p->id : '/admin/programmes' }}">&larr; {{ $p->exists ? $p->title_en : 'Programmes' }}</a></p>
<h1>{{ $p->exists ? 'Edit programme' : 'New programme' }}</h1>
<form method="post" action="{{ $p->exists ? '/admin/programmes/'.$p->id.'/edit' : '/admin/programmes' }}">@csrf
<section class="a-card">
    <label for="g-t">Type</label>
    <select id="g-t" name="type">@foreach (\App\Models\Programme::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('type', $p->type) === $k)>{{ $l[1] }}</option>@endforeach</select>
    <label for="g-sw">Title (Swahili)</label><input id="g-sw" name="title_sw" value="{{ old('title_sw', $p->title_sw) }}" maxlength="160" required>
    <label for="g-en">Title (English)</label><input id="g-en" name="title_en" value="{{ old('title_en', $p->title_en) }}" maxlength="160" required>
    <label for="g-f">RehoForms link (where people apply)</label><input id="g-f" name="form_url" value="{{ old('form_url', $p->form_url) }}" placeholder="https://pushsms.rehospace.com/f/abc123">
    <label for="g-st">Applications</label>
    <select id="g-st" name="status">@foreach (['draft' => 'Draft (hidden)', 'open' => 'Open', 'closed' => 'Closed (shown, no Apply button)'] as $k => $l)<option value="{{ $k }}" @selected(old('status', $p->status) === $k)>{{ $l }}</option>@endforeach</select>
</section>
<section class="a-card">
    <h2>Dates, seats, fee</h2>
    <div class="a-inline">
        <label>Starts <input type="date" name="starts_on" value="{{ old('starts_on', $p->starts_on?->format('Y-m-d')) }}"></label>
        <label>Ends <input type="date" name="ends_on" value="{{ old('ends_on', $p->ends_on?->format('Y-m-d')) }}"></label>
        <label>Apply by <input type="date" name="apply_by" value="{{ old('apply_by', $p->apply_by?->format('Y-m-d')) }}"></label>
    </div>
    <label for="g-s">Seats (empty: no limit). Seats are taken only when someone pays.</label><input id="g-s" name="seats" inputmode="numeric" value="{{ old('seats', $p->seats) }}">
    <label for="g-fee">Usual fee, TZS (you can change it for each person when accepting; never shown on the website)</label><input id="g-fee" name="fee_tzs" inputmode="numeric" value="{{ old('fee_tzs', $p->fee_tzs ?? 0) }}" required>
    <label for="g-pd">Days to pay after being accepted (then the place is released)</label><input id="g-pd" name="pay_days" inputmode="numeric" value="{{ old('pay_days', $p->pay_days) }}" required>
    <label for="g-m">Where</label>
    <select id="g-m" name="mode">@foreach (\App\Models\Programme::MODES as $k => $l)<option value="{{ $k }}" @selected(old('mode', $p->mode) === $k)>{{ $l[1] }}</option>@endforeach</select>
</section>
<section class="a-card">
    <h2>Words</h2>
    <label for="g-ssw">Short line (Swahili)</label><input id="g-ssw" name="summary_sw" value="{{ old('summary_sw', $p->summary_sw) }}" maxlength="300">
    <label for="g-sen">Short line (English)</label><input id="g-sen" name="summary_en" value="{{ old('summary_en', $p->summary_en) }}" maxlength="300">
    <label for="g-bsw">Details (Swahili, Markdown)</label><textarea id="g-bsw" name="body_sw" rows="6">{{ old('body_sw', $p->body_sw) }}</textarea>
    <label for="g-ben">Details (English, Markdown)</label><textarea id="g-ben" name="body_en" rows="6">{{ old('body_en', $p->body_en) }}</textarea>
    <label for="g-jsw">Joining SMS after paying (Swahili): start date, place, what to bring</label><textarea id="g-jsw" name="joining_sw" rows="2" maxlength="300">{{ old('joining_sw', $p->joining_sw) }}</textarea>
    <label for="g-jen">Joining SMS after paying (English)</label><textarea id="g-jen" name="joining_en" rows="2" maxlength="300">{{ old('joining_en', $p->joining_en) }}</textarea>
    <label for="g-slug">Web address part (empty: made from the title)</label><input id="g-slug" name="slug" value="{{ old('slug', $p->slug) }}" pattern="[a-z0-9-]+">
</section>
<button class="a-btn wide">Save</button>
</form>
@endsection
