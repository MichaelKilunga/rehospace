@extends('admin.layout')
@section('title', $c->title)
@section('content')
<div class="a-head"><h1>{{ $c->title }}</h1><a class="a-link" href="{{ $c->url() }}" target="_blank" rel="noopener">Open on the site <i class="fas fa-arrow-up-right-from-square"></i></a></div>
<p class="small"><a href="/admin/learning">&larr; All courses</a> · {{ (int) $counts->running }} taking it by SMS · {{ (int) $counts->finished }} finished · {{ (int) $counts->stopped }} stopped</p>

<section class="a-card">
    <div class="a-head"><h2>Lessons</h2>@if ($canEdit)<a class="a-btn sm" href="/admin/learning/courses/{{ $c->id }}/lessons/new"><i class="fas fa-plus"></i> New lesson</a>@endif</div>
    @forelse ($lessons as $i => $l)
        <div class="a-row">
            <span>{{ $l->sort }}. <a href="{{ $canEdit ? '/admin/learning/lessons/'.$l->id : $l->url() }}"><strong>{{ $l->title }}</strong></a>
                <small class="muted">@if (! $l->published_at) draft @elseif ($l->isLive()) live since {{ $l->published_at->timezone('Africa/Dar_es_Salaam')->format('d M Y') }} @else scheduled {{ $l->published_at->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }} @endif</small></span>
            <span class="a-actions">
                <a class="a-link" href="{{ $l->url() }}" target="_blank" rel="noopener">View</a>
                @if ($canEdit && $l->isLive() && $c->status === 'published')
                    <form method="post" action="/admin/learning/lessons/{{ $l->id }}/announce">@csrf<button class="a-link">Tell learners</button></form>
                @endif
            </span>
        </div>
    @empty
        <p class="muted">No lessons yet.</p>
    @endforelse
    <p class="muted small mt">Learners get lessons in this order (the number before each title). People who already finished the course don't get later lessons by themselves: use "Tell learners" for those.</p>
</section>

@if ($canEdit)
<details class="a-card" @if ($errors->any()) open @endif>
    <summary><strong>Course details</strong></summary>
    <form method="post" action="/admin/learning/courses/{{ $c->id }}" class="mt">@csrf
        @include('admin.learning-course-fields')
        <button class="a-btn mt">Save course</button>
    </form>
</details>
@endif
@endsection
