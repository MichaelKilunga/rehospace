<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $rules = \App\Support\PaymentRules::class;
    $i = $sw ? 0 : 1;
    $here = $sw ? '/sw/malipo-kidijitali' : '/digital-payments';
    $b = $sw ? '/sw' : '';
    $k = $kind ? $rules::KINDS[$kind] : null;
    $call = ['#lead', $sw ? 'Nipigieni' : 'Call me'];
    $offers = [
        'daycare' => ['fa-children', $sw ? 'Pokea ada kwa simu, risiti itoke yenyewe' : 'Take fees by phone, receipts go out by themselves',
            $sw ? 'Tukishaunganisha akaunti ya malipo ya kituo chako, DaycareMIS inamtumia mzazi SMS yenye kiungo cha kulipia. Pesa inaingia kwako moja kwa moja, na deni linapungua hapo hapo.' : 'Once we connect your centre\'s payment account, DaycareMIS sends the parent an SMS with a link to pay. The money goes straight to you and the balance goes down at once.',
            'https://daycare.rehospace.com/register?ref=MALIPO', $sw ? 'Jaribu DaycareMIS siku 7 bure' : 'Try DaycareMIS free for 7 days'],
        'school' => ['fa-school', $sw ? 'Tuzungumze kuhusu shule yako' : 'Let us talk about your school',
            $sw ? 'Tukusaidie kupanga namna ya kupokea ada kidijitali, kujua nani amelipa, na kuwakumbusha wazazi kwa SMS.' : 'We can help you take fees digitally, know who has paid, and remind parents by SMS.', ...$call],
        'food' => ['fa-utensils', $sw ? 'Jua kila mauzo ya siku' : 'Know every sale of the day',
            $sw ? 'RehoPOS inaandika kila mauzo, inatoa risiti na kukuonyesha faida ya siku, hata mtandao ukikatika. Tuzungumze uone kama inaufaa mgahawa au hoteli yako.' : 'RehoPOS records every sale, gives a receipt and shows the day\'s profit, even when the internet is down. Talk to us to see if it fits your restaurant or hotel.', ...$call],
        'venue' => ['fa-calendar-check', $sw ? 'Jua nani amelipa na nani bado' : 'Know who has paid and who has not',
            $sw ? 'Tunatengeneza mfumo wa kupokea malipo ya ukumbi au uanachama kwa simu, wenye risiti na orodha ya waliolipa.' : 'We build systems that take venue or membership payments by phone, with receipts and a list of who has paid.', ...$call],
        'rent' => ['fa-house', $sw ? 'Jua nani amelipa kodi na nani bado' : 'Know who has paid rent and who has not',
            $sw ? 'Pango inawakumbusha wapangaji kwa SMS, inaandaa mikataba na inakuonyesha faida ya kila mwezi.' : 'Pango reminds tenants by SMS, prepares contracts and shows your profit every month.', 'https://pango.rehospace.com', $sw ? 'Fungua Pango' : 'Open Pango'],
        'custom' => ['fa-diagram-project', $sw ? 'Mfumo unaofuata kazi yako' : 'A system that fits your work',
            $sw ? 'Tueleze unavyopokea malipo leo. Tutakushauri njia rahisi ya kuanza, hata kama ni Lipa Namba na kumbukumbu nzuri tu kwa sasa.' : 'Tell us how you take payments today. We will suggest the simplest way to start, even if that is only a pay number and good records for now.', ...$call],
        'shop' => ['fa-store', $sw ? 'Jua duka lako limeingiza nini leo' : 'Know what your shop made today',
            $sw ? 'RehoPOS inaandika kila mauzo na kila deni, na inafanya kazi bila intaneti.' : 'RehoPOS records every sale and every debt, and works without internet.', $b.'/download/rehopos', $sw ? 'Pakua RehoPOS, jaribu siku 7 bure' : 'Download RehoPOS, 7 days free'],
        'pharmacy' => ['fa-prescription-bottle-medical', $sw ? 'Endesha duka la dawa bila kubahatisha' : 'Run your pharmacy without guesswork',
            $sw ? 'PillPointOne inaandika mauzo, inakuonyesha dawa zinazokaribia kuisha muda, na inafanya kazi bila intaneti.' : 'PillPointOne records sales, shows medicine close to expiry, and works without internet.', $b.'/download/pillpointone', $sw ? 'Pakua PillPointOne, jaribu siku 7 bure' : 'Download PillPointOne, 7 days free'],
        'ask' => ['fa-comments', $sw ? 'Una swali?' : 'A question?', $sw ? 'Tuachie namba, tutakupigia tukujibu.' : 'Leave your number and we will call you.', ...$call],
    ];
    $say = [
        'yes' => [$sw ? 'Ndiyo, yanakuhusu' : 'Yes, it applies to you', 'pc-yes', 'fa-circle-exclamation'],
        'no' => [$sw ? 'Hapana, hayakuhusu moja kwa moja' : 'No, it does not apply to you directly', 'pc-no', 'fa-circle-check'],
        'maybe' => [$sw ? 'Tangazo halisemi wazi' : 'The notice does not say clearly', 'pc-maybe', 'fa-circle-question'],
    ];
@endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Malipo ya kidijitali: je, yanakuhusu?' : 'Digital payments: does the new rule apply to you?' }}</h1>
        <p class="lead mt-3">
            @if ($late)
                {{ $sw ? 'Baadhi ya malipo sasa lazima yapokelewe kidijitali. Muda wa kujiandaa uliisha 31 Desemba 2026.' : 'Some payments must now be electronic. The time to prepare ended on 31 December 2026.' }}
            @else
                {{ $sw ? 'Baadhi ya malipo lazima yapokelewe kidijitali. Waliokuwa tayari wanayapokea wana mpaka 31 Desemba 2026.' : 'Some payments must be electronic. Those who were already receiving them have until 31 December 2026.' }}
            @endif
        </p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section pt-4" id="angalia">
    <div class="container" style="max-width:860px">
        @if (! $k)
            <h2 class="h4 mb-3">{{ $sw ? 'Unapokea malipo gani?' : 'Which payments do you receive?' }}</h2>
            <div class="pick-grid">
                @foreach ($rules::KINDS as $key => $o)
                    <a href="{{ $here }}?kwa={{ $key }}#angalia"><i class="fas {{ $o[0] }}"></i><span>{{ $o[1 + $i] }}</span></a>
                @endforeach
            </div>
        @elseif (! $answer)
            <p class="mb-2"><a href="{{ $here }}#angalia">&larr; {{ $sw ? 'Rudi' : 'Back' }}</a></p>
            <h2 class="h4 mb-3">{{ $k[1 + $i] }}: {{ $sw ? 'ipi kati ya hizi?' : 'which one?' }}</h2>
            <div class="pick-list">
                @foreach ($k['ask'] as $key => $o)
                    <a href="{{ $here }}?kwa={{ $kind }}&amp;ni={{ $key }}#angalia"><span>{{ $o[$i] }}</span><i class="fas fa-arrow-right"></i></a>
                @endforeach
            </div>
        @else
            @php [$head, $cls, $ico] = $say[$answer['is']]; $o = $offers[$answer['offer']]; @endphp
            <p class="mb-2"><a href="{{ $here }}#angalia">&larr; {{ $sw ? 'Angalia malipo mengine' : 'Check another payment' }}</a></p>
            <div class="pc-answer {{ $cls }}">
                <p class="small mb-1">{{ $answer['label'][$i] }}</p>
                <h2 class="h3"><i class="fas {{ $ico }} me-2"></i>{{ $head }}</h2>
                @if ($answer['is'] === 'yes')
                    <p>{{ $sw ? 'Yako kwenye kipengele cha '.$answer['item'].' cha tangazo:' : 'It is item '.$answer['item'].' of the notice:' }} <em>{{ $rules::ITEMS[$answer['item']][$i] }}.</em></p>
                    <p class="mb-0">{{ $sw ? 'Anayelipa na anayepokea wote wanatakiwa kutumia njia ya kidijitali: mitandao ya simu, benki, kadi au mashine ya malipo.' : 'Both the payer and the receiver must use an electronic way: mobile money, bank, card or a payment machine.' }}</p>
                @elseif ($answer['is'] === 'no')
                    <p class="mb-0">{{ $sw ? 'Malipo haya hayamo kwenye vipengele 9 vya tangazo, kwa hiyo hulazimiki kuacha cash. Hata hivyo, mteja anayelipa kwa simu anakuachia kumbukumbu, na hiyo ni faida kwako.' : 'This payment is not among the 9 items of the notice, so you do not have to stop taking cash. Still, a customer who pays by phone leaves you a record, which is good for you.' }}</p>
                @elseif ($kind === 'ada')
                    <p class="mb-0">{{ $sw ? 'Tangazo linataja shule za awali, sio vituo vya kulea watoto pekee. Ukiwa na darasa la awali, linakuhusu. Kama huna uhakika, uliza TRA au mwanasheria wako.' : 'The notice names pre-primary schools, not centres that only care for children. If you have a pre-primary class, it applies. If unsure, ask TRA or your lawyer.' }}</p>
                @else
                    <p class="mb-0">{{ $sw ? 'Linganisha na vipengele 9 vilivyo hapa chini. Kama malipo yako hayamo, tangazo halikuhusu moja kwa moja. Ukiwa na shaka, uliza TRA au mwanasheria wako.' : 'Compare with the 9 items below. If your payment is not there, the notice does not apply to you directly. If in doubt, ask TRA or your lawyer.' }}</p>
                @endif
            </div>
            @if ($answer['is'] !== 'no')
                <h3 class="h5 mt-4">{{ $sw ? 'Anza hivi' : 'How to start' }}</h3>
                <ol class="hub-steps mt-3">
                    <li>{{ $sw ? 'Chukua namba ya malipo ya biashara (Lipa Namba) kutoka M-Pesa, Airtel Money, Mixx by Yas, HaloPesa au benki yako. Mteja analipa hata kwa simu ya kitochi.' : 'Get a business pay number from M-Pesa, Airtel Money, Mixx by Yas, HaloPesa or your bank. A customer can pay even from a basic phone.' }}</li>
                    <li>{{ $sw ? 'Andika kila malipo kwa jina la aliyelipa. Kupokea pesa ni rahisi. Kazi ni kujua nani amelipa na nani bado.' : 'Record each payment with the payer\'s name. Receiving the money is easy. The work is knowing who has paid and who has not.' }}</li>
                    <li>{{ $sw ? 'Mpe kila aliyelipa risiti, pasiwe na ubishi baadaye.' : 'Give everyone who pays a receipt, so nobody argues later.' }}</li>
                </ol>
            @endif
            <div class="pc-offer">
                <i class="fas {{ $o[0] }}"></i>
                <div><h3 class="h5">{{ $o[1] }}</h3><p>{{ $o[2] }}</p><a class="btn btn-brand" href="{{ $o[3] }}">{{ $o[4] }}</a></div>
            </div>
            <p class="mt-3"><a class="btn btn-outline-brand btn-sm" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode(($sw ? 'Malipo ya kidijitali: angalia kama yanakuhusu ' : 'Digital payments: check if it applies to you ').rtrim(config('site.url'), '/').$here) }}"><i class="fab fa-whatsapp me-2"></i>{{ $sw ? 'Mtumie mwenzako aangalie' : 'Send it to a friend' }}</a></p>
        @endif

        <h2 class="h4 mt-5">{{ $sw ? 'Tangazo linasema nini' : 'What the notice says' }}</h2>
        <p>{{ $sw ? 'Ni Tangazo la Serikali Na. 158C la 30 Juni 2026, lililoanza kazi 1 Julai 2026. Waliokuwa wakipokea malipo haya kabla ya tarehe hiyo walipewa miezi 6 kuweka njia ya kidijitali.' : 'It is Government Notice No. 158C of 30 June 2026, in force from 1 July 2026. Those already receiving these payments were given six months to set up an electronic way.' }}</p>
        <details class="faq-item"><summary>{{ $sw ? 'Malipo 9 yaliyotajwa' : 'The 9 payments listed' }}</summary>
            <ol class="mt-2">@foreach ($rules::ITEMS as $t)<li>{{ $t[$i] }}</li>@endforeach</ol></details>
        <details class="faq-item"><summary>{{ $sw ? 'Je, kuna adhabu?' : 'Is there a penalty?' }}</summary><p>{{ $sw ? 'Tangazo lenyewe halitaji adhabu. Hilo halimaanishi hakuna sheria nyingine inayohusika, kwa hiyo jiandae mapema.' : 'The notice itself does not set a penalty. That does not mean no other law applies, so prepare early.' }}</p></details>
        <details class="faq-item"><summary>{{ $sw ? 'Duka la kawaida linahusika?' : 'Does it apply to an ordinary shop?' }}</summary><p>{{ $sw ? 'Hapana, isipokuwa likiwa ndani ya shopping mall. Ni hivyo hivyo kwa duka la dawa.' : 'No, unless it is inside a shopping mall. The same goes for a pharmacy.' }}</p></details>
        <p class="small text-muted mt-3"><a href="{{ $rules::SOURCE }}" target="_blank" rel="noopener">{{ $sw ? 'Soma tangazo rasmi (TRA, PDF)' : 'Read the official notice (TRA, PDF)' }}</a>. {{ $sw ? 'Haya ni maelezo ya kukusaidia kuelewa, sio ushauri wa kisheria.' : 'This is information to help you understand, not legal advice.' }}</p>

        <div class="hub-dl mt-5"><h2 class="h4">{{ $sw ? 'Unataka msaada wa kuanza? Tukupigie.' : 'Want help starting? We will call you.' }}</h2>
            @include('hub.lead-form', ['source' => 'payments', 'ask' => $sw ? 'Unapokea malipo gani, na unayapokeaje leo?' : 'Which payments do you receive, and how do you take them today?', 'about' => $answer ? $answer['label'][1] : null])</div>
    </div>
</section>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => [
    ['@type' => 'Question', 'name' => $sw ? 'Je, kuna adhabu kwenye GN 158C?' : 'Does GN 158C set a penalty?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $sw ? 'Tangazo lenyewe halitaji adhabu.' : 'The notice itself does not set a penalty.']],
    ['@type' => 'Question', 'name' => $sw ? 'Je, GN 158C inahusu duka la kawaida au duka la dawa?' : 'Does GN 158C apply to an ordinary shop or pharmacy?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $sw ? 'Hapana, isipokuwa likiwa ndani ya shopping mall.' : 'No, unless it is inside a shopping mall.']],
]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
