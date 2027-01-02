@php
    use App\Support\Access;
    $isOwner = Access::isOwner();
    $staffUser = Access::staff();
    $viewingAs = Access::viewingAs();
    $signedIn = $isOwner || $staffUser;
    $ver = substr(md5_file(public_path('css/admin.css')).md5_file(public_path('js/admin.js')), 20, 24);
    $here = '/'.trim(request()->path(), '/');
    $allowed = fn ($who) => $who === 'staff' ? (bool) $staffUser : ($who === 'owner' ? $isOwner : Access::can($who));
    // The three used every day sit on top; the rest fold into groups. Only the group you are in opens by itself.
    $groups = ! $signedIn ? [] : array_filter(array_map(fn ($items) => array_filter($items, fn ($i) => $allowed($i[2])), [
        '' => [
            '/admin' => ['fas fa-house', 'Home', 'owner'], '/admin/today' => ['fas fa-hand-pointer', 'Today', 'today'],
            '/admin/leads' => ['fas fa-phone-volume', 'Leads', 'leads'],
        ],
        'Sales' => [
            '/admin/customers' => ['fas fa-address-book', 'Customers', 'customers'], '/admin/orders' => ['fas fa-file-invoice', 'Orders', 'orders'],
            '/admin/offers' => ['fas fa-bullhorn', 'Offers', 'offers'], '/admin/agents' => ['fas fa-handshake', 'Agents', 'agents'],
            '/admin/partners' => ['fas fa-people-carry-box', 'Partners', 'partners'],
        ],
        'Money' => [
            '/admin/money' => ['fas fa-sack-dollar', 'Money', 'owner'], '/admin/payments' => ['fas fa-money-bill-wave', 'Payments', 'owner'],
        ],
        'Marketing' => [
            '/admin/posts' => ['fas fa-calendar-days', 'Posts', 'posts'], '/admin/articles' => ['fas fa-newspaper', 'Blog', 'posts'],
            '/admin/videos' => ['fas fa-video', 'Videos', 'posts'], '/admin/music' => ['fas fa-music', 'Music', 'posts'],
            '/admin/messages' => ['fas fa-comment-sms', 'Messages', 'messages'], '/admin/subscribers' => ['fas fa-people-roof', 'Familia', 'subscribers'],
            '/admin/visitors' => ['fas fa-chart-line', 'Visitors', 'visitors'], '/admin/workspace' => ['fas fa-photo-film', 'Workspace', 'workspace'],
        ],
        'Teaching' => [
            '/admin/programmes' => ['fas fa-user-graduate', 'Programmes', 'programmes'], '/admin/learning' => ['fas fa-book-open-reader', 'Lessons', 'learning'],
            '/admin/academy' => ['fas fa-graduation-cap', 'Academy', 'academy'], '/admin/store' => ['fas fa-store', 'Store', 'store'],
        ],
        'Settings' => [
            '/admin/website' => ['fas fa-pen-ruler', 'Website', 'website'], '/admin/stats' => ['fas fa-chart-simple', 'Stats', 'stats'],
            '/admin/staff' => ['fas fa-id-badge', 'Staff', 'owner'], '/admin/security' => ['fas fa-shield-halved', 'Security', 'owner'],
            '/admin/server' => ['fas fa-server', 'Server', 'server'], '/admin/audit' => ['fas fa-clock-rotate-left', 'Audit log', 'audit'],
            '/admin/me' => ['fas fa-user', 'My account', 'staff'],
        ],
    ]));
    $flat = array_merge(...array_values($groups ?: [[]]));
    $isOn = fn ($href) => $here === $href || ($href !== '/admin' && str_starts_with($here.'/', $href.'/'));
    $badges = ! $signedIn ? [] : array_filter([
        '/admin/today' => Access::can('today') ? \App\Models\PostTarget::whereIn('status', ['manual', 'failed', 'held'])->count() : 0,
        '/admin/leads' => Access::can('leads') ? \App\Models\Lead::where('status', 'new')->count() : 0,
    ]);
    $bottom = array_slice($flat, 0, 4, true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="a-ver" content="{{ $ver }}">
    <title>@yield('title', 'Admin') | RehoSpace</title>
    <link rel="icon" href="/favicon.ico">
    <script>try { const t = localStorage.getItem('a-theme'); if (t) document.documentElement.dataset.theme = t; } catch (e) {}</script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="/css/admin.css?v={{ $ver }}">
</head>
<body @class(['a-in' => $signedIn])>
@if ($signedIn)
    <aside class="a-side" id="a-side" aria-label="Admin menu">
        <a href="{{ $isOwner ? '/admin' : Access::home() }}" class="a-brand"><img src="/img/logo.webp" alt="" width="32" height="32"><span>RehoSpace<small>Admin</small></span></a>
        <nav>
            @foreach ($groups as $name => $items)
                @php $mine = collect(array_keys($items))->contains($isOn); $count = collect($items)->keys()->sum(fn ($h) => $badges[$h] ?? 0); @endphp
                @if ($name === '')
                    <div class="a-nav-top">
                @else
                    <details class="a-group" data-group="{{ $name }}" @if ($mine) open data-here @endif>
                    <summary>{{ $name }}@if ($count)<b>{{ $count > 99 ? '99+' : $count }}</b>@endif<i class="fas fa-chevron-down"></i></summary>
                @endif
                @foreach ($items as $href => [$icon, $label])
                    <a href="{{ $href }}" @class(['on' => $isOn($href)]) @if ($isOn($href)) aria-current="page" @endif><i class="{{ $icon }}"></i><span>{{ $label }}</span>@if ($n = $badges[$href] ?? 0)<b>{{ $n > 99 ? '99+' : $n }}</b>@endif</a>
                @endforeach
                {!! $name === '' ? '</div>' : '</details>' !!}
            @endforeach
        </nav>
        <div class="a-side-foot">
            <button type="button" data-theme-toggle><i class="fas fa-moon"></i><span>Dark or light</span></button>
            <form method="post" action="/admin/logout" data-native>@csrf<button><i class="fas fa-arrow-right-from-bracket"></i><span>Sign out</span></button></form>
        </div>
    </aside>
    <button type="button" class="a-shade" data-menu aria-label="Close the menu" tabindex="-1"></button>
@endif
<div class="a-body">
    <header class="a-top">
        @if ($signedIn)
            <strong class="a-top-title" id="a-title">@yield('title', 'Admin')</strong>
            <button type="button" class="a-search" data-search><i class="fas fa-magnifying-glass"></i><span>Search or jump to…</span><kbd>Ctrl K</kbd></button>
            <a class="a-who" href="{{ $isOwner ? '/admin/security' : '/admin/me' }}" title="{{ $isOwner ? 'Security' : 'My account' }}"><i class="fas fa-circle-user"></i><span>{{ $isOwner ? 'Owner' : $staffUser->name }}</span></a>
        @else
            <a href="/" class="a-brand"><img src="/img/logo.webp" alt="" width="28" height="28"><span>RehoSpace Admin</span></a>
        @endif
    </header>
    <main @class(['a-main', 'wide' => trim($__env->yieldContent('wide')) !== '']) id="a-main" tabindex="-1">
        @if ($viewingAs && $staffUser)
            <div class="a-alert warn a-viewas"><i class="fas fa-user-secret"></i> You are seeing the admin as <strong>{{ $staffUser->name }}</strong> ({{ $staffUser->role?->name }}). What you do is logged as "viewed as". <form method="post" action="/admin/view-as/stop" data-native>@csrf<button class="a-btn sm">Back to owner</button></form></div>
        @endif
        @if (session('status'))<div class="a-alert ok" data-flash="ok" role="status">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="a-alert bad" data-flash="bad" role="alert">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="a-alert bad" data-flash="bad" role="alert">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
</div>
@if ($signedIn)
    <nav class="a-bottom" id="a-bottom" aria-label="Shortcuts">
        @foreach ($bottom as $href => [$icon, $label])
            <a href="{{ $href }}" @class(['on' => $isOn($href)])><i class="{{ $icon }}"></i><span>{{ $label }}</span>@if ($n = $badges[$href] ?? 0)<b>{{ $n > 99 ? '99+' : $n }}</b>@endif</a>
        @endforeach
        <button type="button" data-menu><i class="fas fa-bars"></i><span>Menu</span></button>
    </nav>
    <dialog class="a-dialog a-cmd" id="a-cmd" aria-label="Search">
        <input type="search" id="a-cmd-q" placeholder="Page, post code, lead name…" autocomplete="off" aria-label="Search"
            data-posts="{{ Access::can('posts') ? 1 : '' }}" data-leads="{{ Access::can('leads') ? 1 : '' }}">
        <div id="a-cmd-list"></div>
    </dialog>
@endif
<dialog class="a-dialog" id="a-confirm"><p></p><div class="a-actions"><button type="button" class="a-btn sm ghost" value="no">Cancel</button><button type="button" class="a-btn sm" value="yes">Yes, go on</button></div></dialog>
<div class="a-toasts" id="a-toasts" aria-live="polite"></div>
<div class="a-progress" id="a-progress"></div>
<div id="a-scripts">@stack('scripts')</div>
<script src="/js/admin.js?v={{ $ver }}"></script>
</body>
</html>
