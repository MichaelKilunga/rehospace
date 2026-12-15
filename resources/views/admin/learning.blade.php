@extends('admin.layout')
@section('title', 'Free lessons')
@section('content')
<div class="a-head"><h1>Free lessons</h1><a class="a-link" href="/learn" target="_blank" rel="noopener">/learn <i class="fas fa-arrow-up-right-from-square"></i></a></div>
@if (! $on)<div class="a-alert warn">Free lessons are switched off: visitors get "page not found" at /learn and /sw/learn, and no lesson SMS go out. Staff can still open the pages to check them. Turn on "Free lessons" on the Home page when the first course is ready.</div>@endif
<p class="muted small">Each course is written in one language. Visitors read lessons online, or tap "send me the lessons" to get lesson 1 by SMS at once and the next one every few days (08:00–20:00). Every SMS has a link to stop that course.</p>

@forelse ($courses as $c)
    <a class="a-card a-row a-rowlink" href="/admin/learning/courses/{{ $c->id }}">
        <span><strong>{{ $c->title }}</strong>
            <small class="muted">{{ strtoupper($c->lang) }} · {{ $c->lessons_count }} lessons · {{ $c->running_count }} learners by SMS · every {{ $c->drip_days }} days</small></span>
        <span class="a-chip {{ $c->status === 'published' ? 'ok' : 'warn' }}">{{ ucfirst($c->status) }}</span>
    </a>
@empty
    <div class="a-card"><p class="muted">No courses yet.</p></div>
@endforelse

@if ($canEdit)
<details class="a-card" @if ($courses->isEmpty() || $errors->any()) open @endif>
    <summary><strong>New course</strong></summary>
    <form method="post" action="/admin/learning/courses" class="mt">@csrf
        @include('admin.learning-course-fields', ['c' => new \App\Models\LearnCourse])
        <button class="a-btn mt">Save course</button>
    </form>
</details>
@endif
@endsection
