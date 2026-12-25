@extends('admin.layout')
@section('title', 'Today')
@section('wide', '1')
@section('content')
@php
    $canToday = \App\Support\Access::can('today', 'edit');
    $tiktokOn = (bool) \App\Models\PlatformAccount::for('tiktok');
    $tz = \App\Http\Controllers\Admin\PostsController::TZ;
    $icons = ['facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $names = ['linkedin' => 'LinkedIn', 'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp'];
    $words = ['pending' => 'Waiting', 'posting' => 'Posting', 'posted' => 'Posted', 'manual' => 'Post by hand',
        'held' => 'Held', 'failed' => 'Failed', 'skipped' => 'Skipped'];
    $open = ['facebook' => 'https://www.facebook.com/'.$facebookPage, 'instagram' => 'https://www.instagram.com/',
        'threads' => 'https://www.threads.net/', 'linkedin' => 'https://www.linkedin.com/feed/', 'pinterest' => 'https://www.pinterest.com/pin-creation-tool/',
        'tiktok' => 'https://www.tiktok.com/upload', 'whatsapp' => config('hub.whatsapp_channel')];
    $moving = fn ($p) => $p->targets->contains(fn ($t) => in_array($t->status, ['pending', 'posting'], true));
@endphp
<div class="a-head">
    <h1>{{ $left ? $left.' to post by hand' : 'Nothing waits for you' }}</h1>
    <span class="muted small">{{ now()->timezone($tz)->format('l j F, H:i') }}</span>
</div>
@if (! \App\Models\Setting::enabled('poster'))
    <div class="a-alert bad">The Auto-poster is off. Turn it on under <a href="/admin#switches">Switches</a> so posts go out on time.</div>
@endif
@if (! $chosen)
    <div class="a-card"><p class="muted">No posts for these days yet.</p></div>
@else
<div class="t-wrap" @if ($live) data-live="1" @endif>
    <nav class="t-list" aria-label="Posts">
        @foreach ($groups as $group => $list)
            <p>{{ $group }}</p>
            @foreach ($list as $p)
                @php
                    $todoHere = $p->targets->filter(fn ($t) => $t->needsHand())->count();
                    $at = $p->publish_at->copy()->timezone($tz);
                @endphp
                <a href="/admin/today?post={{ $p->id }}" data-pick="{{ $p->id }}" @class(['t-item', 'on' => $p->is($chosen)])>
                    @if ($p->cover)<img src="/media/{{ $p->cover }}" alt="" loading="lazy">@else<span class="a-thumb"></span>@endif
                    <span><strong>{{ $at->isToday() ? $at->format('H:i') : $at->format('D j, H:i') }}</strong><em>{{ $p->code }}</em><em class="t-name">{{ $p->title }}</em></span>
                    @if ($todoHere)<b class="a-chip warn">{{ $todoHere }}</b>
                    @elseif ($p->status === 'draft')<b class="a-chip off">Paused</b>
                    @elseif ($p->publish_at->isPast() && ! $moving($p))<b class="a-chip ok" title="Finished">✓</b>@endif
                </a>
            @endforeach
        @endforeach
    </nav>

    <div>
    @foreach ($posts as $post)
        @php
            $hand = $post->targets->filter(fn ($t) => $t->needsHand());
            $rest = $post->targets->reject(fn ($t) => $t->needsHand());
            $count = $post->targets->where('status', '!=', 'skipped')->count();
            $posted = $post->targets->where('status', 'posted')->count();
            $nextTodo = $todo->first(fn ($p) => ! $p->is($post));
        @endphp
        <section class="a-card" data-panel="{{ $post->id }}" @if (! $post->is($chosen)) hidden @endif>
            <div class="t-head">
                @if ($post->cover)<img src="/media/{{ $post->cover }}" alt="" loading="lazy">@endif
                <div>
                    <h2>{{ $post->code }} · {{ $post->title }}</h2>
                    <p class="muted small" style="margin:0">{{ $post->publish_at->copy()->timezone($tz)->format('D d M, H:i') }} · <a href="{{ $post->shareUrl() }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $post->shareUrl()) }}</a>@if (\App\Support\Access::can('posts')) · <a href="/admin/posts/{{ $post->id }}">Post details</a>@endif</p>
                    <div class="t-bar"><span style="width:{{ $count ? round($posted / $count * 100) : 0 }}%"></span></div>
                    <small class="muted">{{ $posted }} of {{ $count }} platforms posted</small>
                </div>
            </div>

            @foreach ($hand as $t)
                @php
                    $name = $names[$t->platform] ?? ucfirst($t->platform);
                    $m = $media[$t->id];
                @endphp
                <div class="t-job">
                    <h3><i class="{{ $icons[$t->platform] ?? 'fas fa-share' }}"></i> {{ $name }} <span class="a-chip {{ $t->status === 'manual' ? 'warn' : 'bad' }}">{{ $words[$t->status] }}</span></h3>
                    @if ($t->error)<p class="small bad">{{ $t->error }}</p>@endif
                    <div class="t-do">
                        @if ($canToday && $t->canRetry())
                            <form method="post" action="/admin/targets/{{ $t->id }}/retry">@csrf<button class="a-btn sm"><i class="fas fa-rotate-right"></i> Try now</button></form>
                        @endif
                        @if ($t->platform === 'tiktok' && $canToday && $tiktokOn)<a class="a-btn sm" href="/admin/tiktok/post?target={{ $t->id }}"><i class="fab fa-tiktok"></i> Post to TikTok</a>@endif
                        @if ($m)<button type="button" class="a-btn sm ghost" data-share="{{ parse_url($m['url'], PHP_URL_PATH) }}" data-caption="cap-{{ $t->id }}" hidden><i class="fas fa-share-nodes"></i> <span>Share to {{ $name }}</span></button>@endif
                        <button type="button" class="a-btn sm ghost" data-copy="cap-{{ $t->id }}"><i class="fas fa-copy"></i> <span>Copy caption</span></button>
                        @if ($m)<a class="a-btn sm ghost" href="{{ $m['url'] }}" download><i class="fas fa-download"></i> {{ $m['kind'] === 'video' ? 'Download video' : 'Download image' }}</a>@endif
                        @if ($open[$t->platform] ?? null)<a class="a-btn sm ghost" href="{{ $open[$t->platform] }}" target="_blank" rel="noopener"><i class="fas fa-arrow-up-right-from-square"></i> {{ $t->platform === 'whatsapp' ? 'Open Channel' : 'Open '.$name }}</a>@endif
                        @if ($canToday)<form method="post" action="/admin/targets/{{ $t->id }}/done">@csrf<button class="a-btn sm"><i class="fas fa-check"></i> I posted it</button></form>@endif
                    </div>
                    <details><summary>See the caption</summary><textarea id="cap-{{ $t->id }}" readonly rows="7" aria-label="{{ $name }} caption">{{ $captions[$t->id] }}</textarea></details>
                </div>
            @endforeach

            @if ($canToday && $hand->where('status', 'manual')->count() > 1)
                <form method="post" action="/admin/posts/{{ $post->id }}/done-by-hand" class="mt" data-confirm="Mark every platform that says “Post by hand” for {{ $post->code }} as posted?">@csrf<button class="a-btn sm ghost"><i class="fas fa-check-double"></i> I posted them all</button></form>
            @endif

            @if ($hand->isEmpty() && $post->publish_at->isPast() && $nextTodo)
                <div class="t-next"><span><i class="fas fa-circle-check"></i> Nothing more to do by hand for {{ $post->code }}.</span><a class="a-btn sm" href="/admin/today?post={{ $nextTodo->id }}" data-pick="{{ $nextTodo->id }}">Next: {{ $nextTodo->code }} <i class="fas fa-arrow-right"></i></a></div>
            @endif

            <div class="t-rest">
                @foreach ($rest as $t)
                    @php
                        $again = $t->status === 'pending' && $t->canRetry();
                        $line = $words[$t->status] ?? $t->status;
                        if ($t->posted_at) $line .= ' '.$t->posted_at->copy()->timezone($tz)->format('D H:i');
                        if ($again) $line .= ': the last try did not work'.($t->next_try_at ? ', next try at '.$t->next_try_at->copy()->timezone($tz)->format('H:i') : '').'. '.$t->error;
                        elseif ($t->error) $line .= ': '.$t->error;
                    @endphp
                    <div class="a-row">
                        <span><i class="{{ $icons[$t->platform] ?? 'fas fa-share' }}"></i> {{ $names[$t->platform] ?? ucfirst($t->platform) }}
                            <small class="{{ $t->status === 'posted' ? 'ok' : ($again ? 'warn-t' : 'muted') }}">{{ $line }}</small></span>
                        <span class="a-actions">
                            @if ($t->permalink)<a href="{{ $t->permalink }}" target="_blank" rel="noopener" class="a-btn sm ghost">View</a>@endif
                            @if ($canToday && $again)<form method="post" action="/admin/targets/{{ $t->id }}/retry">@csrf<button class="a-btn sm">Try now</button></form>@endif
                        </span>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
    </div>
</div>
@endif
@endsection
