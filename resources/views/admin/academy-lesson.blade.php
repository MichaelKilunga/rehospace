@extends('admin.layout')
@section('title', $les->exists ? $les->title_en : 'New lesson')
@section('content')
<p class="small"><a href="/admin/academy/courses/{{ $c->id }}">&larr; {{ $c->title_en }}</a></p>
<h1>{{ $les->exists ? $les->title_en : 'New lesson' }}</h1>
<form method="post" action="{{ $les->exists ? '/admin/academy/lessons/'.$les->id : '/admin/academy/courses/'.$c->id.'/lessons' }}" enctype="multipart/form-data">@csrf
<section class="a-card">
    <label for="l-sw">Title (Swahili)</label><input id="l-sw" name="title_sw" value="{{ old('title_sw', $les->title_sw) }}" maxlength="160" required>
    <label for="l-en">Title (English)</label><input id="l-en" name="title_en" value="{{ old('title_en', $les->title_en) }}" maxlength="160" required>
    <label for="l-v">Video link (YouTube or Vimeo plays on the page; unlisted YouTube is fine)</label>
    <input id="l-v" name="video_url" value="{{ old('video_url', $les->video_url) }}" placeholder="https://youtu.be/...">
    <label for="l-m">Minutes it takes</label><input id="l-m" name="minutes" inputmode="numeric" value="{{ old('minutes', $les->minutes) }}">
    <label for="l-o">Order in the course</label><input id="l-o" name="sort" inputmode="numeric" value="{{ old('sort', $les->sort) }}">
    <label for="l-bsw">Lesson (Swahili, Markdown)</label><textarea id="l-bsw" name="body_sw" rows="14">{{ old('body_sw', $les->body_sw) }}</textarea>
    <label for="l-ben">Lesson (English, Markdown)</label><textarea id="l-ben" name="body_en" rows="14">{{ old('body_en', $les->body_en) }}</textarea>
    <label for="l-f">File for learners (PDF, ZIP, Office, picture; up to 60 MB) — private, only paid learners can download</label>
    @if ($les->file_key)<p class="small muted">Now: {{ $les->file_name }}. Choose a file only to replace it.</p>@endif
    <input id="l-f" name="file" type="file">
    <fieldset class="a-checks mt"><label><input type="checkbox" name="published" value="1" @checked(old('published', $les->published))> Published</label></fieldset>
</section>
<button class="a-btn wide">Save</button>
</form>
@endsection
