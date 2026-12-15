<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : ''; $partner = $kind === 'partner';
    $states = ['applied' => $sw ? 'Tunalipitia ombi lako. Tutakupigia.' : 'We are reviewing your application. We will call you.',
        'approved' => $sw ? 'Umekubaliwa. Hatua iliyobaki ni kukubali makubaliano.' : 'You are approved. The last step is to accept the agreement.',
        'active' => $sw ? 'Wasifu wako umekubaliwa.' : 'Your profile is approved.',
        'paused' => $sw ? 'Wasifu wako umesimamishwa kwa sasa. Tuandikie WhatsApp.' : 'Your profile is paused. Message us on WhatsApp.',
        'declined' => $sw ? 'Kwa sasa hatukuweza kukuchukua. Asante kwa kuomba.' : 'We could not take you on this time. Thank you for applying.'];
    $pay = ['owed' => $sw ? 'Utalipwa' : 'To be paid', 'paid' => $sw ? 'Umelipwa' : 'Paid', 'void' => $sw ? 'Imefutwa' : 'Cancelled'];
    $v = fn ($k) => old($k, $p?->$k);
@endphp
<section class="page-hero"><div class="container">
    <h1>{{ $partner ? ($sw ? 'Mshirika wa RehoSpace' : 'RehoSpace Partner') : ($sw ? 'Wasifu wangu wa kazi' : 'My work profile') }}</h1>
    @if (! $p)<p class="lead mt-3">{{ $partner ? ($sw ? 'Una ujuzi lakini wateja wanataka kampuni? Fanya kazi chini ya jina la RehoSpace.' : 'You have the skills but clients want a company? Work under the RehoSpace name.') : ($sw ? 'Jaza wasifu wako ili kampuni zinazotafuta watu zikuone.' : 'Fill in your profile so companies looking for people can find you.') }}</p>@endif</div>
    @{{MOUNTAINS}}
</section>
<section class="section"><div class="container" style="max-width:760px">
    @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @foreach ($errors->all() as $e)<div class="alert alert-danger">{{ $e }}</div>@endforeach
    @if ($p)<div class="hub-dl mb-4"><p class="mb-0">{{ $states[$p->status] }}</p>
        @if ($p->agreed_at)<p class="mt-2 mb-0"><a href="/partners/me/agreement" target="_blank" rel="noopener">{{ $sw ? 'Makubaliano uliyoyakubali' : 'The agreement you accepted' }}</a></p>@endif</div>@endif

    @if ($agreement)
        <div class="hub-dl mb-4" id="sign">
            <h2 class="h4">{{ $sw ? 'Soma makubaliano' : 'Read the agreement' }}</h2>
            <div style="white-space:pre-line;max-height:420px;overflow:auto;border:1px solid #ddd;border-radius:8px;padding:12px" tabindex="0">{{ $agreement }}</div>
            @unless ($byOwner)
                <form method="POST" action="{{ $b }}/partners/me/code" class="mt-3">@csrf<button class="btn {{ $codeSent ? 'btn-outline-brand' : 'btn-brand btn-lg' }}">{{ $codeSent ? ($sw ? 'Tuma code nyingine' : 'Send another code') : ($sw ? 'Nimesoma, nitumie code' : 'I have read it, send me a code') }}</button></form>
                @if ($codeSent)
                    <form method="POST" action="{{ $b }}/partners/me/sign" class="hub-form mt-3">@csrf
                        <label class="form-label" for="pc">{{ $sw ? 'Code uliyotumiwa kwa SMS' : 'The code from the SMS' }}</label><input id="pc" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="form-control mb-2" required>
                        <label class="d-block mb-3"><input type="checkbox" name="accept" value="1" required> {{ $sw ? 'Nimesoma na ninakubali makubaliano haya.' : 'I have read and accept this agreement.' }}</label>
                        <button class="btn btn-brand btn-lg">{{ $sw ? 'Nakubali' : 'I accept' }}</button>
                    </form>
                @endif
            @endunless
        </div>
    @elseif ($p?->status === 'approved')
        <div class="hub-dl mb-4"><p class="mb-0">{{ $sw ? 'Makubaliano yanaandaliwa. Tutakutumia SMS yakiwa tayari.' : 'The agreement is being prepared. We will text you when it is ready.' }}</p></div>
    @endif

    @if ($earnings->isNotEmpty())
        <h2 class="h5">{{ $sw ? 'Mapato' : 'Earnings' }}</h2>
        <ul class="list-group mb-4">@foreach ($earnings as $e)<li class="list-group-item d-flex justify-content-between"><span>{{ $e->order->title }}<br><small class="text-muted">{{ $e->created_at->format('d/m/Y') }} · {{ $pay[$e->status] }}{{ $e->paid_note ? ' · '.$e->paid_note : '' }}</small></span><strong class="text-nowrap">{{ \App\Models\StoreProduct::money($e->amount_tzs) }}</strong></li>@endforeach</ul>
    @endif

    @if ($p?->status !== 'declined' && ! $byOwner)
    <details class="hub-dl" @if (! $p || $errors->any()) open @endif><summary class="fw-bold">{{ $p ? ($sw ? 'Badilisha wasifu' : 'Change my profile') : ($sw ? 'Jaza hapa' : 'Fill this in') }}</summary>
        <form method="POST" action="{{ $url }}" class="hub-form mt-3">@csrf
            <label class="form-label" for="pn">{{ $sw ? 'Jina kamili' : 'Full name' }}</label><input id="pn" name="name" maxlength="80" class="form-control mb-2" value="{{ $v('name') ?? $m->name }}" required @readonly($p?->agreed_at)>
            <label class="form-label" for="ph">{{ $sw ? 'Unafanya nini? (mfano: Natengeneza tovuti na mifumo)' : 'What do you do? (example: I build websites and systems)' }}</label><input id="ph" name="headline" maxlength="120" class="form-control mb-2" value="{{ $v('headline') }}" required>
            <label class="form-label" for="ps">{{ $sw ? 'Ujuzi wako, tenganisha kwa mkato' : 'Your skills, separated by commas' }}</label><input id="ps" name="skills" maxlength="300" class="form-control mb-2" placeholder="PHP, Laravel, Flutter" value="{{ $v('skills') }}" required>
            <label class="form-label" for="pci">{{ $sw ? 'Mji' : 'Town' }}</label><input id="pci" name="city" maxlength="60" class="form-control mb-2" value="{{ $v('city') }}">
            <label class="form-label" for="pl">{{ $sw ? 'Link ya kazi zako (kama ipo)' : 'Link to your work (if you have one)' }}</label><input id="pl" name="portfolio_url" type="url" maxlength="300" class="form-control mb-2" value="{{ $v('portfolio_url') }}">
            <label class="form-label" for="pa">{{ $sw ? 'Kazi ulizowahi kufanya' : 'Work you have done' }}</label><textarea id="pa" name="about" rows="4" maxlength="2000" class="form-control mb-2">{{ $v('about') }}</textarea>
            <label class="form-label" for="pr">{{ $sw ? 'Watu wanaokufahamu kikazi: jina na simu (hatuonyeshi kwenye tovuti)' : 'People who know your work: name and phone (never shown on the website)' }}</label><textarea id="pr" name="references" rows="2" maxlength="1000" class="form-control mb-2">{{ $v('references') }}</textarea>
            <label class="d-block mb-3"><input type="checkbox" name="public_ok" value="1" @checked($p ? $p->public_ok : false)> {{ $partner ? ($sw ? 'Nakubali jina, ujuzi na kazi zangu zionekane kwenye tovuti ya RehoSpace. Namba yangu haitaonyeshwa.' : 'I agree that my name, skills and work are shown on the RehoSpace website. My number is not shown.')
                : ($sw ? 'Nakubali jina langu la kwanza, ujuzi na mji vionekane kwenye tovuti ya RehoSpace. Namba yangu haitaonyeshwa.' : 'I agree that my first name, skills and town are shown on the RehoSpace website. My number is not shown.') }}</label>
            <button class="btn btn-brand btn-lg w-100">{{ $p ? ($sw ? 'Hifadhi' : 'Save') : ($sw ? 'Tuma ombi' : 'Send my application') }}</button>
        </form></details>
    @endif
</div></section>
