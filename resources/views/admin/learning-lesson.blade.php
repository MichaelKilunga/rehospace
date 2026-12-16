@extends('admin.layout')
@section('title', $l->exists ? 'Edit lesson' : 'New lesson')
@section('content')
@php $tz = 'Africa/Dar_es_Salaam'; $state = ! $l->published_at ? 'draft' : ($l->isLive() ? 'now' : 'later'); @endphp
<h1>{{ $l->exists ? $l->title : 'New lesson' }}</h1>
<p class="small"><a href="/admin/learning/courses/{{ $c->id }}">&larr; {{ $c->title }}</a> · written in {{ $c->lang === 'sw' ? 'Kiswahili' : 'English' }}
    @if ($l->exists) · <a href="{{ $l->url() }}" target="_blank" rel="noopener">See it on the site</a>@endif</p>
<form method="post" action="{{ $l->exists ? '/admin/learning/lessons/'.$l->id : '/admin/learning/courses/'.$c->id.'/lessons' }}" class="a-card" enctype="multipart/form-data">@csrf
    <label for="l-title">Title</label><input id="l-title" name="title" maxlength="160" required value="{{ old('title', $l->title) }}">
    <label for="l-summary">One line about it (optional)</label><input id="l-summary" name="summary" maxlength="300" value="{{ old('summary', $l->summary) }}">
    <label for="l-body">Lesson (Markdown: **bold**, # heading, - list, [link](https://…), ![picture](https://…), `code`)</label>
    <textarea id="l-body" name="body" rows="22" spellcheck="true" style="font-family:ui-monospace,monospace">{{ old('body', $l->body) }}</textarea>
    <div class="a-two">
        <div><label for="l-pic">Add a picture (JPG, PNG or WebP, up to 4 MB)</label><input id="l-pic" name="picture" type="file" accept="image/jpeg,image/png,image/webp">@error('picture')<p class="a-err">{{ $message }}</p>@enderror</div>
        <div><label for="l-pict">What the picture shows</label><input id="l-pict" name="picture_text" maxlength="120"></div>
    </div>
    <p class="muted small">It goes to the top of the lesson, or where you write [picture].</p>
    <div class="a-two">
        <div><label for="l-video">Video link (YouTube or Vimeo, optional)</label><input id="l-video" name="video_url" type="url" maxlength="300" value="{{ old('video_url', $l->video_url) }}"></div>
        <div><label for="l-min">Minutes to read or watch</label><input id="l-min" name="minutes" type="number" min="1" max="600" value="{{ old('minutes', $l->minutes) }}"></div>
    </div>
    <div class="a-two">
        <div><label for="l-sort">Lesson number (order)</label><input id="l-sort" name="sort" type="number" min="0" max="999" value="{{ old('sort', $l->sort) }}"></div>
        <div><label for="l-slug">Web address (optional)</label><input id="l-slug" name="slug" maxlength="80" pattern="[a-z0-9-]+" value="{{ old('slug', $l->slug) }}" placeholder="made from the title"></div>
    </div>
    <fieldset class="mt"><legend>When should it appear?</legend>
        <label class="a-check"><input type="radio" name="publish" value="draft" @checked(old('publish', $state) === 'draft')> Draft (only staff can open it)</label>
        <label class="a-check"><input type="radio" name="publish" value="now" @checked(old('publish', $state) === 'now')> Publish now</label>
        <label class="a-check"><input type="radio" name="publish" value="later" @checked(old('publish', $state) === 'later')> Publish on</label>
        <input name="publish_at" type="datetime-local" value="{{ old('publish_at', $l->published_at && $state === 'later' ? $l->published_at->timezone($tz)->format('Y-m-d\TH:i') : '') }}" aria-label="Date and time (Tanzania)">
    </fieldset>
    @if (! $l->isLive())
        <label class="a-check mt"><input type="checkbox" name="tell_learners" value="1" @checked(old('tell_learners'))> When it goes live now, prepare a message to learners who match this course (you check it before sending)</label>
    @endif
    <button class="a-btn mt">Save lesson</button>
</form>
@endsection
