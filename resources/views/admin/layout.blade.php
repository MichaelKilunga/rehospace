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
<header class="a-top">
    <a href="/admin" class="a-brand"><img src="/img/logo.webp" alt="" width="28" height="28"> RehoSpace Admin</a>
    @if (session('owner') === true)
        <span class="a-actions"><a class="a-link" href="/admin/security">Security</a><form method="post" action="/admin/logout">@csrf<button class="a-link">Sign out</button></form></span>
    @endif
</header>
@if (session('owner') === true)
    @php
        $nav = ['/admin' => ['fas fa-house', 'Home'], '/admin/posts' => ['fas fa-calendar-days', 'Posts'], '/admin/today' => ['fas fa-hand-pointer', 'Today'],
            '/admin/leads' => ['fas fa-user-group', 'Leads'], '/admin/stats' => ['fas fa-chart-simple', 'Stats'], '/admin/audit' => ['fas fa-clock-rotate-left', 'Audit log'], '/admin/server' => ['fas fa-server', 'Server'], '/admin/security' => ['fas fa-shield-halved', 'Security']];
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
