<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $go = ['rehopos' => [$b.'/download/rehopos', $sw ? 'Pakua RehoPOS, siku 7 bure' : 'Download RehoPOS, 7 days free'],
        'pillpointone' => [$b.'/download/pillpointone', $sw ? 'Pakua PillPointOne, siku 7 bure' : 'Download PillPointOne, 7 days free'],
        'pushsms' => ['https://pushsms.rehospace.com/register?ref=ZANA', $sw ? 'Fungua akaunti ya PushSMS bure' : 'Open a free PushSMS account'],
        'daycare' => ['https://daycare.rehospace.com/register?ref=ZANA', $sw ? 'Jaribu DaycareMIS siku 7 bure' : 'Try DaycareMIS free for 7 days']][$tool[3]];
    $money = 'type="text" inputmode="decimal" autocomplete="off" class="form-control"';
@endphp
<section class="page-hero py-4">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $sw ? '/sw/zana' : '/tools' }}">{{ $sw ? 'Zana za bure' : 'Free tools' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $t['name'] }}</li></ol></nav>
        <h1 class="h2">{{ $t['h1'] }}</h1>
        <p class="mb-0">{{ $t['lead'] }}</p>
    </div>
</section>
<section class="section pt-4">
    <div class="container" style="max-width:760px">
        <div class="tool" data-tool="{{ $kind }}" data-text="{{ json_encode($text, JSON_UNESCAPED_UNICODE) }}">
            @if ($kind !== 'tax')
                <p class="tool-cur"><label for="t-cur">{{ $sw ? 'Sarafu' : 'Currency' }}</label>
                    <select id="t-cur" data-cur>@foreach (config('tools.currencies') as $c)<option>{{ $c }}</option>@endforeach</select></p>
            @endif

            @if ($kind === 'profit')
                <div class="tool-grid">
                    <div><label for="t1">{{ $sw ? 'Umenunua moja kwa' : 'You paid, for one' }}</label><input id="t1" name="cost" {!! $money !!}></div>
                    <div><label for="t2">{{ $sw ? 'Unauza moja kwa' : 'You sell one for' }}</label><input id="t2" name="price" {!! $money !!}></div>
                    <div><label for="t3">{{ $sw ? 'Au ongeza asilimia' : 'Or add a percentage' }}</label><input id="t3" name="markup" {!! $money !!} placeholder="25"></div>
                    <div><label for="t4">{{ $sw ? 'Matumizi ya siku (si lazima)' : 'Daily costs (optional)' }}</label><input id="t4" name="expenses" {!! $money !!}></div>
                </div>
            @elseif ($kind === 'expiry')
                @foreach ([1, 2] as $n)
                    <div class="tool-row" data-row>
                        <div class="full"><label>{{ $sw ? 'Jina la bidhaa' : 'Item name' }}<input type="text" data-f="name" maxlength="60" class="form-control"></label></div>
                        <div><label>{{ $sw ? 'Idadi iliyopo' : 'Quantity' }}<input data-f="qty" {!! $money !!}></label></div>
                        <div><label>{{ $sw ? 'Ulinunua moja kwa' : 'Cost of one' }}<input data-f="cost" {!! $money !!}></label></div>
                        <div><label>{{ $sw ? 'Unauza ngapi kwa siku' : 'Sold per day' }}<input data-f="sales" {!! $money !!}></label></div>
                        <div><label>{{ $sw ? 'Siku zilizobaki' : 'Days left' }}<input data-f="days" {!! $money !!}></label></div>
                        <button type="button" class="tool-del" data-del aria-label="{{ $sw ? 'Ondoa' : 'Remove' }}">&times;</button>
                    </div>
                @endforeach
                <button type="button" class="btn btn-outline-brand btn-sm" data-add><i class="fas fa-plus me-2"></i>{{ $sw ? 'Ongeza bidhaa' : 'Add an item' }}</button>
            @elseif ($kind === 'receipt')
                <div class="tool-grid">
                    <div><label for="r1">{{ $sw ? 'Aina' : 'Type' }}</label><select id="r1" name="type" class="form-select"><option value="receipt">{{ $sw ? 'Risiti' : 'Receipt' }}</option><option value="invoice">{{ $sw ? 'Ankara' : 'Invoice' }}</option><option value="proforma">Proforma</option></select></div>
                    <div><label for="r2">{{ $sw ? 'Jina la biashara' : 'Business name' }}</label><input id="r2" name="shop" type="text" maxlength="60" class="form-control" autocomplete="organization"></div>
                    <div><label for="r3">{{ $sw ? 'Jina la mteja (si lazima)' : 'Customer name (optional)' }}</label><input id="r3" name="customer" type="text" maxlength="60" class="form-control"></div>
                    <div><label for="r4">{{ $sw ? 'Simu au anwani yako' : 'Your phone or address' }}</label><input id="r4" name="contact" type="text" maxlength="80" class="form-control"></div>
                    <div><label for="r5">{{ $sw ? 'Namba' : 'Number' }}</label><input id="r5" name="no" type="text" maxlength="20" class="form-control" value="001"></div>
                    <div><label for="r6">{{ $sw ? 'Tarehe' : 'Date' }}</label><input id="r6" name="date" type="date" class="form-control"></div>
                </div>
                @foreach ([1, 2] as $n)
                    <div class="tool-row three" data-row>
                        <div class="full"><label>{{ $sw ? 'Bidhaa au huduma' : 'Item or service' }}<input type="text" data-f="name" maxlength="60" class="form-control"></label></div>
                        <div><label>{{ $sw ? 'Idadi' : 'Quantity' }}<input data-f="qty" {!! $money !!}></label></div>
                        <div><label>{{ $sw ? 'Bei ya moja' : 'Price of one' }}<input data-f="price" {!! $money !!}></label></div>
                        <button type="button" class="tool-del" data-del aria-label="{{ $sw ? 'Ondoa' : 'Remove' }}">&times;</button>
                    </div>
                @endforeach
                <button type="button" class="btn btn-outline-brand btn-sm" data-add><i class="fas fa-plus me-2"></i>{{ $sw ? 'Ongeza bidhaa' : 'Add an item' }}</button>
                <div class="tool-grid mt-3"><div><label for="r7">{{ $sw ? 'Amelipa kiasi gani' : 'Amount paid' }}</label><input id="r7" name="paid" {!! $money !!}></div></div>
            @elseif ($kind === 'tax')
                <div class="tool-grid">
                    <div><label for="x1">{{ $sw ? 'Mauzo yako (TZS)' : 'Your sales (TZS)' }}</label><input id="x1" name="turnover" {!! $money !!}></div>
                    <div><label for="x2">{{ $sw ? 'Ni ya' : 'For a' }}</label><select id="x2" name="per" class="form-select"><option value="month">{{ $sw ? 'Mwezi' : 'Month' }}</option><option value="year">{{ $sw ? 'Mwaka' : 'Year' }}</option></select></div>
                </div>
            @elseif ($kind === 'sms')
                <label for="m1">{{ $sw ? 'Ujumbe wako' : 'Your message' }}</label><textarea id="m1" name="text" rows="4" class="form-control" maxlength="2000"></textarea>
                <div class="tool-grid mt-3">
                    <div><label for="m2">{{ $sw ? 'Unatuma kwa watu wangapi' : 'How many people' }}</label><input id="m2" name="people" {!! $money !!}></div>
                    <div><label for="m3">{{ $sw ? 'Bei ya SMS moja (si lazima)' : 'Price of one SMS (optional)' }}</label><input id="m3" name="price" {!! $money !!}></div>
                </div>
            @elseif ($kind === 'fees')
                <div class="tool-grid">
                    <div><label for="f1">{{ $sw ? 'Ada yote' : 'Total fees' }}</label><input id="f1" name="total" {!! $money !!}></div>
                    <div><label for="f2">{{ $sw ? 'Anaanza na (si lazima)' : 'Paid at the start (optional)' }}</label><input id="f2" name="deposit" {!! $money !!}></div>
                    <div><label for="f3">{{ $sw ? 'Awamu zilizobaki' : 'Number of instalments' }}</label><input id="f3" name="times" type="number" min="1" max="24" value="3" inputmode="numeric" class="form-control"></div>
                    <div><label for="f4">{{ $sw ? 'Kila' : 'Every' }}</label><select id="f4" name="every" class="form-select"><option value="month">{{ $sw ? 'Mwezi' : 'Month' }}</option><option value="week">{{ $sw ? 'Wiki' : 'Week' }}</option></select></div>
                    <div><label for="f5">{{ $sw ? 'Awamu ya kwanza' : 'First instalment' }}</label><input id="f5" name="start" type="date" class="form-control"></div>
                    <div><label for="f6">{{ $sw ? 'Jina la mzazi (si lazima)' : 'Parent\'s name (optional)' }}</label><input id="f6" name="who" type="text" maxlength="60" class="form-control"></div>
                </div>
            @endif

            <div class="tool-out" data-out aria-live="polite" hidden></div>
            <div class="tool-do" data-after hidden>
                <button type="button" class="btn btn-whatsapp" data-wa><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Tuma WhatsApp' : 'Send on WhatsApp' }}</button>
                @if ($kind === 'receipt')<button type="button" class="btn btn-brand" data-pic><i class="fas fa-image me-2"></i>{{ $sw ? 'Kama picha' : 'As a picture' }}</button>@endif
                <button type="button" class="btn btn-outline-brand" data-print><i class="fas fa-print me-2"></i>{{ $sw ? 'Chapisha au PDF' : 'Print or PDF' }}</button>
            </div>
            <noscript><p class="alert alert-warning mt-3">{{ $sw ? 'Washa JavaScript kwenye kivinjari chako ili kutumia zana hii.' : 'Turn on JavaScript in your browser to use this tool.' }}</p></noscript>
        </div>
        @if ($kind === 'tax')<p class="small text-muted mt-3">{{ $sw ? 'Chanzo' : 'Source' }}: <a href="https://www.clydeco.com/en/insights/2026/07/tanzania-tax-update-finance-act-2026-highlights" target="_blank" rel="noopener">Clyde &amp; Co, Finance Act 2026</a>. {{ $sw ? 'Sio ushauri wa kodi.' : 'This is not tax advice.' }}</p>@endif
        <p class="small text-muted no-print">{{ $sw ? 'Unachoandika kinabaki kwenye simu yako. Hatukihifadhi, isipokuwa ukituachia namba hapa chini.' : 'What you type stays on your phone. We do not keep it, unless you leave your number below.' }}</p>

        <div class="pc-offer no-print"><i class="fas {{ $tool[2] }}"></i><div><h2 class="h5">{{ $t['offer'][0] }}</h2><p>{{ $t['offer'][1] }}</p><a class="btn btn-brand" href="{{ $go[0] }}">{{ $go[1] }}</a></div></div>

        <div class="hub-dl mt-4 no-print"><h2 class="h5">{{ $sw ? 'Unataka mtu akusaidie? Acha namba.' : 'Want a person to help? Leave your number.' }}</h2>
            @include('hub.lead-form', ['source' => 'tool', 'product' => $tool[3], 'about' => $tool['en']['name'], 'ask' => $sw ? 'Unahitaji nini?' : 'What do you need?', 'result' => true])</div>

        <h2 class="h5 mt-5 no-print">{{ $sw ? 'Zana nyingine' : 'Other tools' }}</h2>
        <div class="pick-grid no-print">@foreach ($others as $x)<a href="{{ $sw ? '/sw/zana/'.$x[1] : '/tools/'.$x[0] }}"><i class="fas {{ $x[2] }}"></i><span>{{ $x[$lang]['name'] }}</span></a>@endforeach</div>
    </div>
</section>
<script src="/js/tools.js?v={{ substr(md5_file(public_path('js/tools.js')), 0, 8) }}" defer></script>
