@extends('admin.layout')
@section('title', $t->name_en)
@section('content')
<p class="small"><a href="/admin/academy">&larr; Reho Academy</a></p>
<div class="a-head"><h1>{{ $t->name_en }}</h1><span class="a-chip {{ $t->active ? 'ok' : 'off' }}">{{ $t->active ? 'Open' : 'Closed' }}</span></div>
<form method="post" action="/admin/academy/tracks/{{ $t->id }}">@csrf
<fieldset @disabled(! $canEdit) style="border:0;padding:0;margin:0">
<section class="a-card">
    <h2>Prices</h2>
    <label for="t-m">Per month (30 days), TZS{{ $t->isKids() ? ', per child' : '' }} — empty: not offered</label>
    <input id="t-m" name="price_month_tzs" inputmode="numeric" value="{{ old('price_month_tzs', $t->price_month_tzs) }}">
    <label for="t-t">Per school term, TZS — empty: not offered</label>
    <input id="t-t" name="price_term_tzs" inputmode="numeric" value="{{ old('price_term_tzs', $t->price_term_tzs) }}">
    @if ($t->isKids())
        <label for="t-s">Sibling discount: % off each extra child paid together</label>
        <input id="t-s" name="sibling_discount" inputmode="numeric" value="{{ old('sibling_discount', $t->sibling_discount) }}">
    @endif
</section>
<section class="a-card">
    <h2>Weekly live class (Google Meet)</h2>
    <label for="t-d">Day</label>
    <select id="t-d" name="live_day"><option value="">No live class</option>@foreach (\App\Models\AcademyTrack::DAYS as $i => $d)<option value="{{ $i }}" @selected((string) old('live_day', $t->live_day) === (string) $i)>{{ $d[1] }}</option>@endforeach</select>
    <label for="t-h">Time (Dar es Salaam), e.g. 16:00</label>
    <input id="t-h" name="live_time" value="{{ old('live_time', $t->live_time) }}" placeholder="16:00">
    <label for="t-l">Length in minutes</label>
    <input id="t-l" name="live_minutes" inputmode="numeric" value="{{ old('live_minutes', $t->live_minutes) }}">
    <label for="t-u">Google Meet link</label>
    <input id="t-u" name="meet_url" value="{{ old('meet_url', $t->meet_url) }}" placeholder="https://meet.google.com/abc-defg-hij">
    <p class="small muted">Paid learners (the parent, for children) get an SMS with this link about an hour before each class. Learners see the "Join" button from 30 minutes before.</p>
</section>
<section class="a-card">
    <h2>Words on the Academy page</h2>
    <label for="t-nsw">Name (Swahili)</label><input id="t-nsw" name="name_sw" value="{{ old('name_sw', $t->name_sw) }}" required>
    <label for="t-nen">Name (English)</label><input id="t-nen" name="name_en" value="{{ old('name_en', $t->name_en) }}" required>
    <label for="t-ssw">Short line (Swahili)</label><input id="t-ssw" name="summary_sw" value="{{ old('summary_sw', $t->summary_sw) }}" maxlength="300">
    <label for="t-sen">Short line (English)</label><input id="t-sen" name="summary_en" value="{{ old('summary_en', $t->summary_en) }}" maxlength="300">
    <label for="t-bsw">More (Swahili, Markdown)</label><textarea id="t-bsw" name="body_sw" rows="5">{{ old('body_sw', $t->body_sw) }}</textarea>
    <label for="t-ben">More (English, Markdown)</label><textarea id="t-ben" name="body_en" rows="5">{{ old('body_en', $t->body_en) }}</textarea>
    <label for="t-o">Order on the page</label><input id="t-o" name="sort" inputmode="numeric" value="{{ old('sort', $t->sort) }}">
    <fieldset class="a-checks mt"><label><input type="checkbox" name="active" value="1" @checked(old('active', $t->active))> Open (shows on the Academy page; people can join and pay)</label></fieldset>
</section>
@if ($canEdit)<button class="a-btn wide">Save</button>@endif
</fieldset>
</form>

<section class="a-card mt">
    <h2>Courses</h2>
    @forelse ($courses as $c)
        <a class="a-row a-rowlink" href="/admin/academy/courses/{{ $c->id }}"><span>{{ $c->title_en }} <small class="muted">{{ $c->lessons_count }} lessons</small></span><span class="a-chip {{ $c->published ? 'ok' : 'off' }}">{{ $c->published ? 'Published' : 'Draft' }}</span></a>
    @empty
        <p class="muted">No courses yet.</p>
    @endforelse
    @if ($canEdit)
        <form method="post" action="/admin/academy/tracks/{{ $t->id }}/courses" class="mt">@csrf
            <label for="c-sw">New course title (Swahili)</label><input id="c-sw" name="title_sw" required>
            <label for="c-en">New course title (English)</label><input id="c-en" name="title_en" required>
            <button class="a-btn sm mt">Add course</button>
        </form>
    @endif
</section>
@endsection
