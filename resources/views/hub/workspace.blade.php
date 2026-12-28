<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $tz = 'Africa/Dar_es_Salaam';
    $colour = ['scheduled' => 'info', 'posting' => 'warning', 'processing' => 'warning', 'posted' => 'success', 'failed' => 'danger', 'cancelled' => 'secondary'];
    $privacy = $sw
        ? ['PUBLIC_TO_EVERYONE' => 'Kila mtu', 'MUTUAL_FOLLOW_FRIENDS' => 'Marafiki', 'FOLLOWER_OF_CREATOR' => 'Wafuasi', 'SELF_ONLY' => 'Mimi tu']
        : ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers', 'SELF_ONLY' => 'Only me'];
@endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Workspace yangu' : 'My workspace' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Unganisha TikTok yako, andaa video, chagua wakati. Tunachapisha kwa ajili yako.' : 'Connect your TikTok, prepare a video, pick a time. We post it for you.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:760px">
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($mode === 'sandbox')
            <div class="alert alert-warning small">{{ $sw
                ? 'Majaribio: hadi TikTok itakapoidhinisha RehoSpace, posti zinaonekana kwako tu (akaunti ya TikTok iwe "private").'
                : 'Test mode: until TikTok approves RehoSpace, posts are visible only to you (the TikTok account must be private).' }}</div>
        @endif

        <h2 class="h4 mb-3"><i class="fab fa-tiktok me-1"></i> TikTok</h2>
        @forelse ($accounts->where('platform', 'tiktok') as $acc)
            <div class="hub-dl mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        @if (! empty($acc->extra['avatar']))<img src="{{ $acc->extra['avatar'] }}" alt="" width="44" height="44" style="border-radius:50%">@endif
                        <div>
                            <div class="fw-bold">{{ $acc->name ?: 'TikTok' }}</div>
                            <div class="small {{ $acc->usable() ? 'text-success' : 'text-danger' }}">{{ $acc->usable() ? ($sw ? 'Imeunganishwa' : 'Connected') : ($sw ? 'Unganisha tena' : 'Connect again') }}</div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        @if ($acc->usable())
                            <a class="btn btn-brand btn-lg" href="{{ $b }}/account/workspace/tiktok/{{ $acc->id }}/new"><i class="fas fa-plus me-1"></i>{{ $sw ? 'Posti mpya' : 'New post' }}</a>
                        @else
                            <a class="btn btn-brand" href="{{ $b }}/account/workspace/tiktok/connect">{{ $sw ? 'Unganisha tena' : 'Connect again' }}</a>
                        @endif
                        <form method="POST" action="{{ $b }}/account/workspace/tiktok/{{ $acc->id }}/disconnect" onsubmit="return confirm('{{ $sw ? 'Ondoa TikTok hii? Posti zilizopangwa zitasitishwa.' : 'Disconnect this TikTok? Scheduled posts will be cancelled.' }}')">@csrf
                            <button class="btn btn-outline-secondary" type="submit">{{ $sw ? 'Ondoa' : 'Disconnect' }}</button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <div class="hub-dl mb-3">
                <p>{{ $sw ? 'Unganisha akaunti yako ya TikTok ili tuchapishe video zako kwa wakati unaochagua.' : 'Connect your TikTok account so we can post your videos at the time you choose.' }}</p>
                <a class="btn btn-brand btn-lg" href="{{ $b }}/account/workspace/tiktok/connect"><i class="fab fa-tiktok me-1"></i>{{ $sw ? 'Unganisha TikTok' : 'Connect TikTok' }}</a>
            </div>
        @endforelse
        @if ($accounts->where('platform', 'tiktok')->isNotEmpty())
            <a class="small" href="{{ $b }}/account/workspace/tiktok/connect">{{ $sw ? '+ Unganisha akaunti nyingine ya TikTok' : '+ Connect another TikTok account' }}</a>
        @endif

        @if (\App\Models\Setting::enabled('pango'))
            <a class="hub-dl d-flex align-items-center gap-3 mt-4 text-decoration-none" href="https://pango.rehospace.com"><i class="fas fa-house fa-lg"></i><span><strong class="d-block">Pango</strong>{{ $sw ? 'Kumbusho la kodi kwa SMS' : 'Rent reminders by SMS' }}</span></a>
        @endif

        <h2 class="h4 mt-5 mb-3">{{ $sw ? 'Zinazokuja' : 'Coming up' }}</h2>
        @forelse ($upcoming as $p)
            @include('hub.workspace-post-row', ['p' => $p])
        @empty
            <p class="text-muted">{{ $sw ? 'Hakuna posti iliyopangwa.' : 'No posts scheduled.' }}</p>
        @endforelse

        @if ($recent->isNotEmpty())
            <h2 class="h4 mt-5 mb-3">{{ $sw ? 'Zilizopita' : 'Earlier' }}</h2>
            @foreach ($recent as $p)
                @include('hub.workspace-post-row', ['p' => $p])
            @endforeach
        @endif

        <div class="mt-4"><a href="{{ $b }}/account"><i class="fas fa-arrow-left me-1"></i>{{ $sw ? 'Akaunti yangu' : 'My account' }}</a></div>
    </div>
</section>
