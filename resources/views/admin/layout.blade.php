<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') | RehoSpace</title>
    <link rel="icon" href="/favicon.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="/css/admin.css?v={{ substr(md5_file(public_path('css/admin.css')), 0, 8) }}">
</head>
<body>
@php
    $isOwner = \App\Support\Access::isOwner();
    $staffUser = \App\Support\Access::staff();
    $viewingAs = \App\Support\Access::viewingAs();
@endphp
<header class="a-top">
    <a href="/admin" class="a-brand"><img src="/img/logo.webp" alt="" width="28" height="28"> RehoSpace Admin</a>
    @if ($isOwner || $staffUser)
        <span class="a-actions"><a class="a-link" href="{{ $isOwner ? '/admin/security' : '/admin/me' }}">{{ $isOwner ? 'Security' : $staffUser->name }}</a><form method="post" action="/admin/logout">@csrf<button class="a-link">Sign out</button></form></span>
    @endif
</header>
@if ($viewingAs && $staffUser)
    <div class="a-alert warn a-viewas"><i class="fas fa-user-secret"></i> You are seeing the admin as <strong>{{ $staffUser->name }}</strong> ({{ $staffUser->role?->name }}). What you do is logged as "viewed as". <form method="post" action="/admin/view-as/stop" style="display:inline">@csrf<button class="a-btn sm">Back to owner</button></form></div>
@endif
@if ($isOwner || $staffUser)
    @php
        $nav = array_filter([
            '/admin' => ['fas fa-house', 'Home', 'owner'], '/admin/posts' => ['fas fa-calendar-days', 'Posts', 'posts'], '/admin/today' => ['fas fa-hand-pointer', 'Today', 'today'],
            '/admin/leads' => ['fas fa-user-group', 'Leads', 'leads'], '/admin/subscribers' => ['fas fa-people-roof', 'Familia', 'subscribers'], '/admin/messages' => ['fas fa-comment-sms', 'Messages', 'messages'], '/admin/store' => ['fas fa-store', 'Store', 'store'], '/admin/orders' => ['fas fa-file-invoice', 'Orders', 'orders'], '/admin/agents' => ['fas fa-handshake', 'Agents', 'agents'], '/admin/partners' => ['fas fa-people-carry-box', 'Partners', 'partners'], '/admin/programmes' => ['fas fa-user-graduate', 'Programmes', 'programmes'], '/admin/learning' => ['fas fa-book-open-reader', 'Lessons', 'learning'], '/admin/academy' => ['fas fa-graduation-cap', 'Academy', 'academy'],
            '/admin/website' => ['fas fa-pen-ruler', 'Website', 'website'], '/admin/stats' => ['fas fa-chart-simple', 'Stats', 'stats'], '/admin/audit' => ['fas fa-clock-rotate-left', 'Audit log', 'audit'],
            '/admin/server' => ['fas fa-server', 'Server', 'server'], '/admin/staff' => ['fas fa-id-badge', 'Staff', 'owner'], '/admin/payments' => ['fas fa-money-bill-wave', 'Payments', 'owner'], '/admin/security' => ['fas fa-shield-halved', 'Security', 'owner'],
            '/admin/me' => ['fas fa-user', 'My account', 'staff'],
        ], fn ($i) => $i[2] === 'staff' ? (bool) $staffUser : ($i[2] === 'owner' ? $isOwner : \App\Support\Access::can($i[2])));
        $here = '/'.trim(request()->path(), '/');
    @endphp
    <nav class="a-nav" aria-label="Admin">
        @foreach ($nav as $href => [$icon, $label])
            <a href="{{ $href }}" @class(['on' => $here === $href || ($href !== '/admin' && str_starts_with($here, $href))])><i class="{{ $icon }}"></i><span>{{ $label }}</span></a>
        @endforeach
    </nav>
@endif
<main class="a-main">
    @if (session('status'))<div class="a-alert ok">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="a-alert bad">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="a-alert bad">{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
@stack('scripts')
<script>document.querySelectorAll('form[data-confirm]').forEach(f => f.addEventListener('submit', e => { if (! confirm(f.dataset.confirm)) e.preventDefault(); }));</script>
</body>
</html>
