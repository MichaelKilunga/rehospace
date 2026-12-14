@extends('admin.layout')
@section('title', $c->title_en)
@section('content')
<p class="small"><a href="/admin/academy/tracks/{{ $c->track->id }}">&larr; {{ $c->track->name_en }}</a></p>
<div class="a-head"><h1>{{ $c->title_en }}</h1><span class="a-chip {{ $c->published ? 'ok' : 'off' }}">{{ $c->published ? 'Published' : 'Draft' }}</span></div>
@if ($canEdit)
<form method="post" action="/admin/academy/courses/{{ $c->id }}" class="a-card">@csrf
    <label for="c-sw">Title (Swahili)</label><input id="c-sw" name="title_sw" value="{{ old('title_sw', $c->title_sw) }}" required>
    <label for="c-en">Title (English)</label><input id="c-en" name="title_en" value="{{ old('title_en', $c->title_en) }}" required>
    <label for="c-ssw">Short line (Swahili)</label><input id="c-ssw" name="summary_sw" value="{{ old('summary_sw', $c->summary_sw) }}" maxlength="300">
    <label for="c-sen">Short line (English)</label><input id="c-sen" name="summary_en" value="{{ old('summary_en', $c->summary_en) }}" maxlength="300">
    <label for="c-o">Order in the track</label><input id="c-o" name="sort" inputmode="numeric" value="{{ old('sort', $c->sort) }}">
    <fieldset class="a-checks mt"><label><input type="checkbox" name="published" value="1" @checked($c->published)> Published (learners see it; only published lessons show)</label></fieldset>
    <button class="a-btn">Save</button>
</form>
@endif
<section class="a-card">
    <div class="a-head"><h2>Lessons</h2>@if ($canEdit)<a class="a-btn sm" href="/admin/academy/courses/{{ $c->id }}/lessons/new"><i class="fas fa-plus"></i> New lesson</a>@endif</div>
    @forelse ($lessons as $les)
        @if ($canEdit)
            <a class="a-row a-rowlink" href="/admin/academy/lessons/{{ $les->id }}"><span>{{ $loop->iteration }}. {{ $les->title_en }} <small class="muted">{{ $les->video_url ? 'video · ' : '' }}{{ $les->file_key ? 'file · ' : '' }}{{ $les->minutes ? $les->minutes.' min' : '' }}</small></span><span class="a-chip {{ $les->published ? 'ok' : 'off' }}">{{ $les->published ? 'Published' : 'Draft' }}</span></a>
        @else
            <div class="a-row"><span>{{ $loop->iteration }}. {{ $les->title_en }}</span><span class="a-chip {{ $les->published ? 'ok' : 'off' }}">{{ $les->published ? 'Published' : 'Draft' }}</span></div>
        @endif
    @empty
        <p class="muted">No lessons yet.</p>
    @endforelse
</section>
@endsection
