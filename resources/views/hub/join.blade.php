<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $b = $sw ? '/sw' : '';
    $t = $sw ? 0 : 1;
    $P = \App\Models\Subscriber::PROFILE;
    $oldTopics = old('topics', $learner ? ['training'] : []);
@endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $b }}/familia">{{ $sw ? 'Jiunge Reho' : 'Join Reho' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Jiunge' : 'Join' }}</li></ol></nav>
        @if ($learner)
            <h1>{{ $sw ? 'Jifunze na RehoSpace' : 'Learn with RehoSpace' }}</h1>
            <p class="lead mt-3">{{ $sw ? 'Pokea masomo, ushauri na nafasi za mafunzo kwa vitendo moja kwa moja kwenye simu yako.' : 'Get lessons, advice and training openings straight to your phone.' }}</p>
        @else
            <h1>{{ $sw ? 'Jiunge na Familia ya RehoSpace' : 'Join the RehoSpace Family' }}</h1>
            <p class="lead mt-3">{{ $sw ? 'Habari, ofa na mafunzo kwa SMS. Unachagua unachotaka, na unaacha wakati wowote.' : 'News, offers and learning by SMS. You choose what you get, and you can stop at any time.' }}</p>
        @endif
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-5">
            <div class="col-lg-7">
                <div class="hub-dl">
                    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
                    <form method="POST" action="{{ $b }}/join" class="hub-form">
                        @csrf
                        <input type="hidden" name="ref" value="{{ $ref }}">
                        @if ($learner)<input type="hidden" name="learner" value="1">@endif
                        <div class="d-none" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

                        <label class="form-label fw-semibold" for="jn">{{ $sw ? 'Jina lako' : 'Your name' }}</label>
                        <input id="jn" name="name" class="form-control mb-3 @error('name') is-invalid @enderror" value="{{ old('name') }}" required maxlength="80" autocomplete="name">
                        @error('name')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror

                        <label class="form-label fw-semibold" for="jp">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label>
                        <input id="jp" type="tel" name="phone" class="form-control mb-1 @error('phone') is-invalid @enderror" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" placeholder="0712 345 678">
                        <p class="small text-muted mb-3">{{ $sw ? 'Tutakutumia code ya kuthibitisha kwa SMS.' : 'We will text you a code to confirm.' }}</p>
                        @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror

                        <label class="form-label fw-semibold" for="je">{{ $sw ? 'Barua pepe' : 'Email' }} <span class="text-muted fw-normal">({{ $sw ? 'si lazima' : 'optional' }})</span></label>
                        <input id="je" type="email" name="email" class="form-control mb-3 @error('email') is-invalid @enderror" value="{{ old('email') }}" maxlength="190" autocomplete="email">
                        @if (\App\Services\FamiliaMail::enabled())
                            <p class="small text-muted">{{ $sw ? 'Ukiiweka, utapata habari kwa barua pepe pia. Tutakutumia kiungo cha kuithibitisha.' : 'Add it to get our news by email too. We will send you a link to confirm it.' }}</p>
                        @endif
                        @error('email')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror

                        @if ($learner)
                            <fieldset class="mb-3">
                                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Kiwango chako' : 'Your level' }}</legend>
                                @foreach ($P['level'] as $k => $l)
                                    <label class="hub-choice"><input type="radio" name="level" value="{{ $k }}" @checked(old('level') === $k) required> {{ $l[$t] }}</label>
                                @endforeach
                                @error('level')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </fieldset>
                            <fieldset class="mb-3">
                                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Unapenda kujifunza nini?' : 'What do you want to learn?' }}</legend>
                                @foreach ($P['interests'] as $k => $l)
                                    <label class="hub-choice"><input type="checkbox" name="interests[]" value="{{ $k }}" @checked(in_array($k, old('interests', []), true))> {{ $l[$t] }}</label>
                                @endforeach
                            </fieldset>
                            <fieldset class="mb-3">
                                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Hali yako kwa sasa' : 'Right now you are' }}</legend>
                                @foreach ($P['situation'] as $k => $l)
                                    <label class="hub-choice"><input type="radio" name="situation" value="{{ $k }}" @checked(old('situation') === $k) required> {{ $l[$t] }}</label>
                                @endforeach
                                @error('situation')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                            </fieldset>
                            <fieldset class="mb-3">
                                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Ungependa kusoma vipi?' : 'How would you like to learn?' }}</legend>
                                @foreach ($P['mode'] as $k => $l)
                                    <label class="hub-choice"><input type="radio" name="mode" value="{{ $k }}" @checked(old('mode') === $k)> {{ $l[$t] }}</label>
                                @endforeach
                            </fieldset>
                            <label class="form-label fw-semibold" for="js">{{ $sw ? 'Chuo au shule' : 'College or school' }} <span class="text-muted fw-normal">({{ $sw ? 'si lazima' : 'optional' }})</span></label>
                            <input id="js" name="school" class="form-control mb-3" value="{{ old('school') }}" maxlength="120">
                            <p class="small text-muted">{{ $sw ? 'Pia ungependa kusikia kuhusu:' : 'Also tell me about:' }}</p>
                        @else
                            <p class="form-label fw-semibold mb-2">{{ $sw ? 'Ungependa kusikia kuhusu nini?' : 'What would you like to hear about?' }}</p>
                        @endif
                        <fieldset class="mb-3">
                            @foreach (\App\Models\Subscriber::TOPICS as $k => $l)
                                @continue($learner && $k === 'training')
                                <label class="hub-choice"><input type="checkbox" name="topics[]" value="{{ $k }}" @checked(in_array($k, $oldTopics, true))> {{ $l[$t] }}</label>
                            @endforeach
                            @error('topics')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </fieldset>

                        <button class="btn btn-brand btn-lg w-100" type="submit"><i class="fas fa-paper-plane me-2"></i>{{ $sw ? 'Nitumie code' : 'Send me the code' }}</button>
                        <p class="small text-muted mt-3 mb-0">{{ $sw ? 'Hatutoi namba yako kwa mtu mwingine. Kuacha: rehospace.com/acha.' : 'We never give your number to anyone else. To stop: rehospace.com/stop.' }} <a href="{{ $b }}/privacy.html">{{ $sw ? 'Faragha' : 'Privacy' }}</a></p>
                    </form>
                </div>
            </div>
            <div class="col-lg-5">
                <h2 class="h4">{{ $sw ? 'Utapata nini?' : 'What you get' }}</h2>
                <ul class="hub-steps mt-3">
                    @if ($learner)
                        <li>{{ $sw ? 'Masomo mafupi ya programming kwa Kiswahili na Kiingereza.' : 'Short programming lessons in Swahili and English.' }}</li>
                        <li>{{ $sw ? 'Taarifa za nafasi za field (IPT) na internship zinapofunguliwa.' : 'News of field attachment (IPT) and internship openings.' }}</li>
                        <li>{{ $sw ? 'Ushauri wa kujenga ujuzi na kazi yako ya teknolojia.' : 'Advice on building your skills and tech career.' }}</li>
                    @else
                        <li>{{ $sw ? 'Habari za mifumo mipya na maboresho.' : 'News of new systems and updates.' }}</li>
                        <li>{{ $sw ? 'Ofa maalum kwa wanafamilia kwanza.' : 'Special offers for family members first.' }}</li>
                        <li>{{ $sw ? 'Vidokezo vya kukuza biashara yako.' : 'Tips to grow your business.' }}</li>
                    @endif
                </ul>
            </div>
        </div>
    </div>
</section>
