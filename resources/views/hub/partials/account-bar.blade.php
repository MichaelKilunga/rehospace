{{-- The header of every signed-in page: who you are, and one tab per area you use. --}}
@php $nav = \App\Support\AccountNav::for(request(), $sw); @endphp
<section class="acc-bar">
    <div class="container" style="max-width:{{ $accWidth ?? 960 }}px">
        <div class="acc-who">
            <span class="acc-avatar" aria-hidden="true">{{ $nav['initial'] }}</span>
            <div class="acc-name">
                <h1>{{ $nav['name'] }}</h1>
                @if ($nav['sub'])<small>{{ $nav['sub'] }}</small>@endif
            </div>
            @if (empty($accNoSignout))
            <form method="POST" action="{{ $nav['signout'] }}" class="acc-out">@csrf<button type="submit" class="btn btn-sm"><i class="fas fa-right-from-bracket"></i><span>{{ $sw ? 'Toka' : 'Sign out' }}</span></button></form>
            @endif
        </div>
        @if ($nav['tabs'])
            <nav class="acc-tabs" aria-label="{{ $sw ? 'Akaunti yangu' : 'My account' }}">
                @foreach ($nav['tabs'] as [$href, $icon, $label, $on])
                    <a href="{{ $href }}" @class(['on' => $on]) @if ($on) aria-current="page" @endif><i class="{{ $icon }}"></i>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </div>
</section>
@if (! empty($accTitle))
<div class="container acc-title" style="max-width:{{ $accWidth ?? 960 }}px"><h2>{{ $accTitle }}</h2>@if (! empty($accLead))<p>{{ $accLead }}</p>@endif</div>
@endif
