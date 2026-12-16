@extends('admin.layout')
@section('title', $a->exists ? 'Edit article' : 'New article')
@section('content')
@php
    $tz = 'Africa/Dar_es_Salaam';
    $state = $a->status === 'draft' ? 'draft' : ($a->isLive() ? 'now' : 'later');
    $faq = collect($a->faq ?? [])->map(fn ($f) => $f['q'].' | '.$f['a'])->implode("\n");
@endphp
<p class="small"><a class="a-link" href="/admin/articles">&larr; All articles</a>@if ($a->exists && $a->isLive()) · <a href="{{ $a->pageUrl() }}" target="_blank" rel="noopener">See it on the blog</a>@endif</p>
<h1>{{ $a->exists ? $a->title : 'Write an article' }}</h1>
@if ($errors->any())<div class="a-alert bad">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ $a->exists ? '/admin/articles/'.$a->id : '/admin/articles' }}" class="a-card" enctype="multipart/form-data">@csrf
    <label for="ar-title">Title</label><input id="ar-title" name="title" maxlength="160" required value="{{ old('title', $a->title) }}">
    <label for="ar-sum">Short summary (shows on Google and on the blog list)</label><textarea id="ar-sum" name="summary" rows="2" maxlength="300" required>{{ old('summary', $a->summary) }}</textarea>
    <label for="ar-body">Article</label>
    <textarea id="ar-body" name="body" rows="22" spellcheck="true" required>{{ old('body', $a->body) }}</textarea>
    <p class="muted small">## before a line makes a heading, - makes a list, **word** makes it bold, [words](https://link) makes a link.</p>
    <label for="ar-pic">Picture at the top (up to 6 MB){{ $a->cover ? ' — there is one already; choose a file to change it' : '' }}</label>
    <input id="ar-pic" name="picture" type="file" accept="image/jpeg,image/png,image/webp">
    <div class="a-two">
        <div><label for="ar-lang">Language</label><select id="ar-lang" name="lang"><option value="sw" @selected(old('lang', $a->lang) === 'sw')>Kiswahili</option><option value="en" @selected(old('lang', $a->lang) === 'en')>English</option></select></div>
        <div><label for="ar-prod">About</label><select id="ar-prod" name="product">@foreach (\App\Models\Post::PRODUCTS as $k => $v)<option value="{{ $k }}" @selected(old('product', $a->product) === $k)>{{ $v }}</option>@endforeach</select></div>
    </div>
    <fieldset class="mt"><legend>When should it appear?</legend>
        <label class="a-check"><input type="radio" name="publish" value="draft" @checked(old('publish', $state) === 'draft')> Draft</label>
        <label class="a-check"><input type="radio" name="publish" value="now" @checked(old('publish', $state) === 'now')> On the blog now</label>
        <label class="a-check"><input type="radio" name="publish" value="later" @checked(old('publish', $state) === 'later')> On this date</label>
        <input name="publish_at" type="datetime-local" value="{{ old('publish_at', $state === 'later' ? $a->publish_at?->copy()->setTimezone($tz)->format('Y-m-d\TH:i') : '') }}" aria-label="Date and time (Tanzania)">
    </fieldset>
    <details class="a-more mt"><summary>More: button, questions, video, web address</summary>
        <label for="ar-cta">Where the button leads</label>
        <select id="ar-cta" name="cta">@foreach ($ctas as $k => $label)<option value="{{ $k }}" @selected(old('cta', $a->cta) === $k)>{{ $label }}</option>@endforeach</select>
        <label for="ar-ctau">Link (only for "Open")</label><input id="ar-ctau" name="cta_url" type="url" value="{{ old('cta_url', $a->cta_url) }}" placeholder="https://...">
        <label for="ar-faq">Questions and answers, one on each line: Question? | Answer</label><textarea id="ar-faq" name="faq" rows="5">{{ old('faq', $faq) }}</textarea>
        <label for="ar-yt">YouTube link</label><input id="ar-yt" name="youtube_url" inputmode="url" value="{{ old('youtube_url', $a->youtube_url) }}" placeholder="https://youtu.be/...">
        <label for="ar-slug">Web address</label><input id="ar-slug" name="slug" maxlength="120" pattern="[a-z0-9-]+" value="{{ old('slug', $a->slug) }}" placeholder="made from the title">
    </details>
    <button class="a-btn wide mt">Save article</button>
</form>
@if ($a->exists)
    <form method="post" action="/admin/articles/{{ $a->id }}/delete" data-confirm="Delete this article? Links to it will stop working.">@csrf<button class="a-link small bad">Delete article</button></form>
@endif
@endsection
