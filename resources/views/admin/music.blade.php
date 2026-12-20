@extends('admin.layout')
@section('title', 'Music')
@section('content')
@php $canEdit = \App\Support\Access::can('posts', 'edit'); @endphp
<h1>Music in posts</h1>
<p class="muted">The music is put inside the video before it goes out. If a person is talking in the video, the voice stays and the music goes low behind it. Your original video is never changed.</p>
@if (! $ready)<div class="a-alert warn">The mixing program (ffmpeg) is not on the server yet. Posts go out without music until it is installed.</div>@endif
@if (! $on)<div class="a-alert warn">Music is off. Turn on "Music in video posts" at Home, under Switches.</div>@endif
<p class="muted small">Picture posts: {{ $pictures ? 'go to Facebook and Instagram as a 30-second video with music.' : 'stay pictures, without music. There is a separate switch for them.' }}</p>

<h2>Songs <span class="a-chip">{{ $tracks->count() }}</span></h2>
@forelse ($tracks as $t)
    <section class="a-card">
        <div class="a-head"><strong>{{ $t->name() }}</strong><span class="a-chip {{ $t->active ? 'ok' : 'off' }}">{{ $t->active ? 'In use' : 'Off' }}</span></div>
        <audio controls preload="none" src="/admin/music/{{ $t->id }}/listen" style="width:100%"></audio>
        <p class="muted small">{{ $t->licence }}@if ($t->meta_only) · Facebook and Instagram only @endif</p>
        @if ($canEdit)
            <details class="a-more"><summary class="small">Change</summary>
                <form method="post" action="/admin/music/{{ $t->id }}">@csrf
                    @include('admin.music-fields', ['t' => $t])
                    <label><input type="checkbox" name="active" value="1" @checked($t->active)> Use this song</label>
                    <button class="a-btn sm">Save</button>
                </form>
                <form method="post" action="/admin/music/{{ $t->id }}/delete" data-confirm="Delete {{ $t->title }}?">@csrf<button class="a-link small bad">Delete</button></form>
            </details>
        @endif
    </section>
@empty
    <div class="a-card"><p class="muted">No songs yet. Posts go out without music.</p></div>
@endforelse

@if ($canEdit)
    <details class="a-card" @if ($tracks->isEmpty() || $errors->any()) open @endif><summary><strong>Add a song</strong></summary>
        <form method="post" action="/admin/music" enctype="multipart/form-data">@csrf
            <label for="song">Song file (MP3, M4A or WAV, up to 30 MB)</label>
            <input type="file" id="song" name="song" accept="audio/*" required>
            @include('admin.music-fields', ['t' => null])
            <label><input type="checkbox" name="rights" value="1" required> We have a licence to use this song in business posts</label>
            <p class="muted small">A song on your phone, Spotify or YouTube is not a licence. Without one, Facebook and Instagram can mute the video or limit the page.</p>
            <button class="a-btn">Add song</button>
        </form>
    </details>
@endif

@if ($next->isNotEmpty())
    <h2>Ready to hear</h2>
    @foreach ($next as $p)
        <section class="a-card"><a class="a-link" href="/admin/posts/{{ $p->id }}">{{ $p->code }} · {{ $p->title }}</a>
            <video class="a-preview" src="/media/{{ $p->music_media['path'] }}" controls playsinline preload="none" @if ($p->cover) poster="/media/{{ $p->cover }}" @endif></video></section>
    @endforeach
@endif
@endsection
