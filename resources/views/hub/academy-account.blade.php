<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $tz = 'Africa/Dar_es_Salaam';
    $money = fn ($v) => \App\Models\StoreProduct::money((int) $v);
    $kidsTrack = $tracks->firstWhere('key', 'kids');
    $selfTracks = $tracks->whereIn('key', ['college', 'career'])->reject(fn ($t) => $learners->contains(fn ($l) => ! $l->is_child && $l->academy_track_id === $t->id));
    $periods = array_filter([
        'month' => $learners->every(fn ($l) => $l->track->price_month_tzs !== null) ? ($sw ? 'Mwezi mmoja (siku 30)' : 'One month (30 days)') : null,
        'term' => $term && $learners->every(fn ($l) => $l->track->price_term_tzs !== null) ? ($sw ? 'Muhula: '.$term->name.' (hadi '.$term->ends_on->format('d/m/Y').')' : 'Term: '.$term->name.' (until '.$term->ends_on->format('d/m/Y').')') : null,
    ]);
    $status = ['pending' => $sw ? 'Inasubiri' : 'Waiting', 'completed' => $sw ? 'Imelipwa' : 'Paid', 'failed' => $sw ? 'Haikufanikiwa' : 'Failed', 'expired' => $sw ? 'Muda umeisha' : 'Expired', 'amount_mismatch' => $sw ? 'Kiasi hakilingani' : 'Wrong amount', 'refunded' => $sw ? 'Imerudishwa' : 'Refunded'];
@endphp
@if ($byOwner)
<div class="alert alert-warning text-center mb-0 rounded-0"><i class="fas fa-user-secret me-1"></i> Viewing as this member. Changes and paying are turned off.
    <form method="POST" action="{{ $b }}/familia/signout" class="d-inline">@csrf<button class="btn btn-sm btn-dark ms-2">Stop viewing</button></form></div>
@endif
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/academy">Reho Academy</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Akaunti' : 'Account' }}</li></ol></nav>
        <h1>{{ $sw ? 'Akaunti ya Reho Academy' : 'Reho Academy account' }}</h1>
        <p class="lead mt-3">{{ $m->name ?: \App\Support\Phone::pretty($m->phone) }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:900px">
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

        @if ($learners->isNotEmpty())
        <h2 class="h4 mb-3">{{ $sw ? 'Wanafunzi' : 'Learners' }}</h2>
        <div class="row g-3 mb-4">
            @foreach ($learners as $l)
                @php [$doneN, $allN] = $l->counts(); @endphp
                <div class="col-md-6">
                    <div class="hub-dl">
                        <span class="hub-tag">{{ $l->track->name($sw) }}</span>
                        <h3 class="h5 mt-2 mb-1">{{ $l->is_child ? $l->first_name : ($sw ? 'Mimi' : 'Me') }}</h3>
                        @if ($l->is_child)<p class="small text-muted mb-1">{{ $sw ? 'Jina la kuingia:' : 'Username:' }} <strong>{{ $l->username }}</strong> · {{ \App\Models\AcademyLearner::AGE_GROUPS[$l->age_group][$sw ? 0 : 1] ?? '' }}</p>@endif
                        <p class="mb-1">
                            @if ($l->isPaid())
                                <span class="text-success"><i class="fas fa-check-circle me-1"></i>{{ $sw ? 'Wazi hadi '.$l->paid_until->timezone($tz)->format('d/m/Y') : 'Open until '.$l->paid_until->timezone($tz)->format('d/m/Y') }}</span>
                            @else
                                <span class="text-danger"><i class="fas fa-lock me-1"></i>{{ $sw ? 'Haijalipiwa' : 'Not paid' }}</span>
                            @endif
                        </p>
                        <p class="small mb-2">{{ $sw ? 'Masomo yaliyokamilika:' : 'Lessons done:' }} {{ $doneN }} / {{ $allN }}{{ $l->last_seen_at ? ($sw ? ' · alisoma mwisho ' : ' · last seen ').$l->last_seen_at->timezone($tz)->format('d/m') : '' }}</p>
                        @if ($l->is_child)
                            <details>
                                <summary class="small">{{ $sw ? 'Badilisha PIN' : 'Change PIN' }}</summary>
                                <form method="POST" action="{{ $b }}/academy/learners/{{ $l->id }}/pin" class="hub-form mt-2">@csrf
                                    <input name="pin" type="password" inputmode="numeric" maxlength="6" class="form-control mb-2" placeholder="{{ $sw ? 'PIN mpya (tarakimu 4-6)' : 'New PIN (4-6 digits)' }}" required>
                                    <input name="pin_confirmation" type="password" inputmode="numeric" maxlength="6" class="form-control mb-2" placeholder="{{ $sw ? 'Rudia PIN' : 'Repeat the PIN' }}" required>
                                    <button class="btn btn-outline-brand btn-sm">{{ $sw ? 'Hifadhi' : 'Save' }}</button>
                                </form>
                            </details>
                        @else
                            <a class="btn btn-brand btn-sm" href="{{ $b }}/academy/learn?track={{ $l->track->key }}">{{ $sw ? 'Soma sasa' : 'Start learning' }}</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @endif

        @if ($learners->isNotEmpty() && $periods)
        <h2 class="h4 mb-3" id="pay">{{ $sw ? 'Lipia masomo' : 'Pay for lessons' }}</h2>
        <div class="hub-dl mb-4">
            @if ($payReady)
            <form method="POST" action="{{ $b }}/academy/pay" class="hub-form" id="apay">@csrf
                <p class="fw-semibold mb-1">{{ $sw ? 'Unamlipia nani?' : 'Who are you paying for?' }}</p>
                @foreach ($learners as $l)
                    <label class="hub-choice"><input type="checkbox" name="learners[]" value="{{ $l->id }}" data-month="{{ (int) $l->track->price_month_tzs }}" data-term="{{ (int) $l->track->price_term_tzs }}" data-kid="{{ $l->is_child && $l->track->isKids() ? 1 : 0 }}" data-sib="{{ (int) $l->track->sibling_discount }}" @checked(! $l->isPaid())> {{ $l->is_child ? $l->first_name : ($sw ? 'Mimi' : 'Me') }} · {{ $l->track->name($sw) }}</label>
                @endforeach
                <p class="fw-semibold mb-1 mt-3">{{ $sw ? 'Kipindi' : 'Period' }}</p>
                @foreach ($periods as $k => $label)
                    <label class="hub-choice"><input type="radio" name="period" value="{{ $k }}" @checked($loop->first)> {{ $label }}</label>
                @endforeach
                <p class="fs-4 fw-bold mt-3 mb-2">{{ $sw ? 'Jumla:' : 'Total:' }} <span id="apay-total">—</span></p>
                <label class="form-label fw-semibold" for="ap">{{ $sw ? 'Namba itakayolipa' : 'Number that pays' }}</label>
                <input id="ap" name="phone" type="tel" class="form-control mb-2" inputmode="tel" value="{{ old('phone', '0'.substr($m->phone, -9)) }}">
                <details class="mb-3"><summary class="small">{{ $sw ? 'Una kuponi?' : 'Have a coupon?' }}</summary><input name="coupon" class="form-control mt-2" value="{{ old('coupon') }}"></details>
                <button class="btn btn-brand btn-lg w-100"><i class="fas fa-mobile-alt me-2"></i>{{ $sw ? 'Lipa kwa simu' : 'Pay by phone' }}</button>
                <p class="small text-muted mt-2 mb-0">{{ $sw ? 'Utapata ujumbe kwenye simu. Weka PIN yako kuthibitisha.' : 'You will get a prompt on your phone. Enter your PIN to confirm.' }}</p>
            </form>
            <script>
            (function () {
                var f = document.getElementById('apay'), out = document.getElementById('apay-total');
                function sum() {
                    var p = (f.querySelector('input[name=period]:checked') || {}).value || 'month', t = 0, kids = 0;
                    f.querySelectorAll('input[name="learners[]"]:checked').forEach(function (c) {
                        var v = +c.dataset[p];
                        if (c.dataset.kid === '1' && kids++ > 0 && +c.dataset.sib > 0) v = v - Math.floor(v * c.dataset.sib / 100);
                        t += v;
                    });
                    out.textContent = 'TZS ' + t.toLocaleString('en-US');
                }
                f.addEventListener('change', sum); sum();
            })();
            </script>
            @else
                <p>{{ $sw ? 'Malipo ya mtandaoni yanakuja. Kwa sasa tuandikie WhatsApp.' : 'Online payment is coming. For now, message us on WhatsApp.' }}</p>
                <a class="btn btn-whatsapp" href="https://wa.me/255745814072?text={{ rawurlencode($sw ? 'Habari, nataka kulipia Reho Academy.' : 'Hello, I want to pay for Reho Academy.') }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp me-2"></i>WhatsApp</a>
            @endif
        </div>
        @endif

        <div class="row g-3 mb-4">
            @if ($kidsTrack)
            <div class="col-md-6">
                <div class="hub-dl">
                    <h2 class="h5"><i class="fas fa-child me-2"></i>{{ $sw ? 'Msajili mtoto (Reho Kids)' : 'Register a child (Reho Kids)' }}</h2>
                    <p class="small text-muted">{{ $sw ? 'Tunahifadhi jina la kwanza, umri na darasa tu. Mtoto hahitaji simu.' : 'We keep only the first name, age group and school level. The child needs no phone.' }}</p>
                    <form method="POST" action="{{ $b }}/academy/children" class="hub-form">@csrf
                        <input name="first_name" class="form-control mb-2" placeholder="{{ $sw ? 'Jina la kwanza' : 'First name' }}" value="{{ old('first_name') }}" maxlength="40" required>
                        <select name="age_group" class="form-select mb-2" required>
                            @foreach (\App\Models\AcademyLearner::AGE_GROUPS as $k => $g)<option value="{{ $k }}" @selected(old('age_group') === $k)>{{ $g[$sw ? 0 : 1] }}</option>@endforeach
                        </select>
                        <input name="school_level" class="form-control mb-2" placeholder="{{ $sw ? 'Darasa / kidato (si lazima)' : 'School class (optional)' }}" value="{{ old('school_level') }}" maxlength="40">
                        <input name="username" class="form-control mb-2" placeholder="{{ $sw ? 'Jina la kuingia, mfano: neema_k' : 'Username, e.g. neema_k' }}" autocapitalize="none" value="{{ old('username') }}" maxlength="30" required>
                        <input name="pin" type="password" inputmode="numeric" maxlength="6" class="form-control mb-2" placeholder="{{ $sw ? 'PIN (tarakimu 4-6)' : 'PIN (4-6 digits)' }}" required>
                        <input name="pin_confirmation" type="password" inputmode="numeric" maxlength="6" class="form-control mb-2" placeholder="{{ $sw ? 'Rudia PIN' : 'Repeat the PIN' }}" required>
                        <button class="btn btn-brand w-100">{{ $sw ? 'Ongeza mtoto' : 'Add child' }}</button>
                    </form>
                </div>
            </div>
            @endif
            @foreach ($selfTracks as $t)
            <div class="col-md-6">
                <div class="hub-dl">
                    <h2 class="h5"><i class="fas {{ $t->key === 'college' ? 'fa-user-graduate' : 'fa-briefcase' }} me-2"></i>{{ $t->name($sw) }}</h2>
                    @if ($t->summary($sw))<p class="small text-muted">{{ $t->summary($sw) }}</p>@endif
                    <form method="POST" action="{{ $b }}/academy/enrol" class="hub-form">@csrf
                        <input type="hidden" name="track" value="{{ $t->key }}">
                        <button class="btn btn-outline-brand w-100">{{ $sw ? 'Jiunge mwenyewe' : 'Join myself' }}</button>
                    </form>
                </div>
            </div>
            @endforeach
        </div>

        @if ($orders->isNotEmpty())
            <h2 class="h5 mb-2">{{ $sw ? 'Malipo' : 'Payments' }}</h2>
            <div class="hub-dl mb-4"><table class="table table-sm mb-0"><tbody>
                @foreach ($orders as $o)
                    <tr><td>{{ $o->created_at->timezone($tz)->format('d/m/Y') }}</td><td>{{ collect($o->lines)->pluck('name')->implode(', ') }}</td><td class="text-nowrap">{{ $money($o->amount_tzs) }}</td><td>{{ $status[$o->status] ?? $o->status }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
        <p class="small text-center"><a href="{{ $b }}/academy/kids">{{ $sw ? 'Ukurasa wa mtoto kuingia' : 'Children sign in here' }}</a> · <a href="{{ $b }}/familia">{{ $sw ? 'Akaunti yangu ya Familia' : 'My Familia account' }}</a></p>
    </div>
</section>
