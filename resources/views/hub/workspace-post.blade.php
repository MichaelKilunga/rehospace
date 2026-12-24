<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php
    $labels = $sw
        ? ['PUBLIC_TO_EVERYONE' => 'Kila mtu', 'MUTUAL_FOLLOW_FRIENDS' => 'Marafiki', 'FOLLOWER_OF_CREATOR' => 'Wafuasi', 'SELF_ONLY' => 'Mimi tu']
        : ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers', 'SELF_ONLY' => 'Only me'];
    $music = '<a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener">Music Usage Confirmation</a>';
    $bc = '<a href="https://www.tiktok.com/legal/page/global/bc-policy/en" target="_blank" rel="noopener">Branded Content Policy</a>';
    $t = $sw ? [
        'agreeMusic' => 'Kwa kuchapisha, unakubali '.$music.' ya TikTok.',
        'agreeBoth' => 'Kwa kuchapisha, unakubali '.$bc.' na '.$music.' ya TikTok.',
        'need' => 'Onyesha kama video inatangaza biashara yako, ya mtu mwingine, au zote.',
        'private' => 'Maudhui ya chapa (branded content) hayawezi kuwa "Mimi tu".',
        'paid' => "Video yako itaandikwa 'Paid partnership'", 'promo' => "Video yako itaandikwa 'Promotional content'",
    ] : [
        'agreeMusic' => "By posting, you agree to TikTok's ".$music.'.',
        'agreeBoth' => "By posting, you agree to TikTok's ".$bc.' and '.$music.'.',
        'need' => 'You need to indicate if your content promotes yourself, a third party, or both.',
        'private' => 'Branded content visibility cannot be set to private.',
        'paid' => "Your video will be labeled as 'Paid partnership'", 'promo' => "Your video will be labeled as 'Promotional content'",
    ];
@endphp
<section class="page-hero">
    <div class="container">
        <h1><i class="fab fa-tiktok me-2"></i>{{ $sw ? 'Posti mpya ya TikTok' : 'New TikTok post' }}</h1>
        <div class="d-flex align-items-center gap-2 mt-3">
            @if (! empty($creator['creator_avatar_url']))<img src="{{ $creator['creator_avatar_url'] }}" alt="" width="44" height="44" style="border-radius:50%">@endif
            <div>{{ $sw ? 'Inachapishwa kwenye' : 'Posting to' }} <strong>{{ $creator['creator_nickname'] ?? $account->name }}</strong>
                @if (! empty($creator['creator_username']))<span class="opacity-75">&#64;{{ $creator['creator_username'] }}</span>@endif</div>
        </div>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:680px">
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        @if ($mode === 'sandbox')<div class="alert alert-warning small">{{ $sw ? 'Majaribio: posti zinaonekana kwako tu hadi TikTok itakapoidhinisha.' : 'Test mode: posts are visible only to you until TikTok approves.' }}</div>@endif

        @if ($blocked)
            <div class="alert alert-danger">{{ $blocked }}</div>
            <a href="{{ $b }}/account/workspace">{{ $sw ? 'Rudi' : 'Back' }}</a>
        @else
        <form method="POST" action="{{ $b }}/account/workspace/tiktok/{{ $account->id }}/new" enctype="multipart/form-data" id="tt-form" class="hub-form">@csrf
            <label class="form-label fw-semibold" for="video">{{ $sw ? 'Video (MP4, MOV au WebM, hadi '.$maxMb.' MB)' : 'Video (MP4, MOV or WebM, up to '.$maxMb.' MB)' }}</label>
            <input class="form-control form-control-lg" type="file" id="video" name="video" accept="video/mp4,video/quicktime,video/webm" required>
            <video id="preview" class="w-100 mt-2 rounded" style="max-height:420px;background:#000" controls playsinline hidden></video>
            <p id="video-error" class="text-danger small mt-1" hidden></p>

            <label class="form-label fw-semibold mt-3" for="title">{{ $sw ? 'Maelezo (caption)' : 'Caption' }}</label>
            <textarea class="form-control" id="title" name="title" rows="4" maxlength="2200" placeholder="{{ $sw ? 'Andika maelezo na #hashtags' : 'Write a caption and #hashtags' }}">{{ old('title') }}</textarea>

            <label class="form-label fw-semibold mt-3" for="privacy">{{ $sw ? 'Nani anaweza kuona video hii' : 'Who can view this video' }}</label>
            <select class="form-select form-select-lg" id="privacy" name="privacy_level" required>
                <option value="" selected disabled>{{ $sw ? 'Chagua nani anaona' : 'Choose who can see this' }}</option>
                @foreach ($creator['privacy_level_options'] ?? [] as $opt)
                    <option value="{{ $opt }}" @selected(old('privacy_level') === $opt)>{{ $labels[$opt] ?? $opt }}</option>
                @endforeach
            </select>
            <p id="privacy-note" class="small text-muted" hidden>{{ $t['private'] }}</p>

            <fieldset class="mt-3">
                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Ruhusu watu' : 'Allow users to' }}</legend>
                @foreach (['comment' => [$sw ? 'Kutoa maoni' : 'Comment', 'comment_disabled'], 'duet' => ['Duet', 'duet_disabled'], 'stitch' => ['Stitch', 'stitch_disabled']] as $k => [$label, $flag])
                    <label class="form-check form-check-inline {{ ! empty($creator[$flag]) ? 'opacity-50' : '' }}">
                        <input class="form-check-input" type="checkbox" name="allow_{{ $k }}" value="1" @disabled(! empty($creator[$flag])) @checked(old('allow_'.$k))> {{ $label }}
                    </label>
                @endforeach
            </fieldset>

            <fieldset class="mt-3">
                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Tangazo au biashara' : 'Disclose video content' }}</legend>
                <label class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" id="disclose" name="disclose" value="1" @checked(old('disclose'))>
                    {{ $sw ? 'Washa kama video hii inatangaza bidhaa au huduma kwa malipo au manufaa.' : 'Turn on to disclose that this video promotes goods or services in exchange for something of value.' }}
                </label>
                <div id="disclose-opts" class="ms-4 mt-2" hidden>
                    <label class="form-check d-block" title="{{ $t['need'] }}"><input class="form-check-input" type="checkbox" id="your-brand" name="your_brand" value="1" @checked(old('your_brand'))>
                        {{ $sw ? 'Biashara yako (Your brand)' : 'Your brand' }} <small class="text-muted">{{ $sw ? 'Unatangaza biashara yako mwenyewe.' : 'You are promoting yourself or your own business.' }}</small></label>
                    <label class="form-check d-block" title="{{ $t['need'] }}"><input class="form-check-input" type="checkbox" id="branded" name="branded_content" value="1" @checked(old('branded_content'))>
                        {{ $sw ? 'Chapa ya mwingine (Branded content)' : 'Branded content' }} <small class="text-muted">{{ $sw ? 'Unatangaza chapa ya mtu au kampuni nyingine.' : 'You are promoting another brand or a third party.' }}</small></label>
                    <p id="label-note" class="small text-info mt-1" hidden></p>
                    <p id="disclose-need" class="small text-muted" hidden>{{ $t['need'] }}</p>
                </div>
            </fieldset>

            <fieldset class="mt-3">
                <legend class="form-label fw-semibold fs-6">{{ $sw ? 'Lini ichapishwe' : 'When to post' }}</legend>
                <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="when" value="now" @checked(old('when', 'now') === 'now')> {{ $sw ? 'Sasa hivi' : 'Now' }}</label>
                <label class="form-check form-check-inline"><input class="form-check-input" type="radio" name="when" value="later" @checked(old('when') === 'later')> {{ $sw ? 'Tarehe na saa' : 'Date and time' }}</label>
                <input class="form-control mt-2" type="datetime-local" id="publish-at" name="publish_at" min="{{ $minWhen }}" max="{{ $maxWhen }}" value="{{ old('publish_at') }}" hidden>
                <small class="text-muted d-block">{{ $sw ? 'Saa za Afrika Mashariki.' : 'East Africa time.' }}</small>
            </fieldset>

            <label class="form-check mt-3">
                <input class="form-check-input" type="checkbox" name="consent" value="1" id="consent" required>
                <span id="declare">{!! $t['agreeMusic'] !!}</span>
            </label>

            <button class="btn btn-brand btn-lg w-100 mt-3" id="post-btn" disabled>{{ $sw ? 'Panga posti' : 'Schedule post' }}</button>
            <div class="progress mt-2" id="up-bar" style="height:10px" hidden><div class="progress-bar" id="up-fill" role="progressbar" style="width:0%"></div></div>
            <p id="up-note" class="small text-danger mt-1" hidden></p>
            <p class="small text-muted mt-2">{{ $sw
                ? 'Baada ya kuchapishwa, TikTok inaweza kuchukua dakika chache kuandaa video kabla haijaonekana kwenye akaunti yako.'
                : 'After it is posted, it may take a few minutes for TikTok to process the video before it appears on your profile.' }}</p>
        </form>
        @endif
        <div class="mt-3"><a href="{{ $b }}/account/workspace"><i class="fas fa-arrow-left me-1"></i>{{ $sw ? 'Workspace yangu' : 'My workspace' }}</a></div>
    </div>
</section>
@if (! $blocked)
<script>
(() => {
    const f = document.getElementById('tt-form');
    if (!f) return;
    const maxSec = {{ (int) ($creator['max_video_post_duration_sec'] ?? 0) }};
    const maxBytes = {{ (int) $maxMb }} * 1048576;
    const $ = id => document.getElementById(id);
    const video = $('video'), preview = $('preview'), vErr = $('video-error'), privacy = $('privacy');
    const disclose = $('disclose'), opts = $('disclose-opts'), yours = $('your-brand'), branded = $('branded');
    const btn = $('post-btn'), declare = $('declare'), labelNote = $('label-note'), need = $('disclose-need'), pNote = $('privacy-note');
    const consent = $('consent'), at = $('publish-at');
    const selfOnly = privacy.querySelector('option[value="SELF_ONLY"]');
    const T = {!! json_encode($t) !!};
    const tooBig = {!! json_encode($sw ? 'Video ni kubwa kuliko '.$maxMb.' MB.' : 'This video is larger than '.$maxMb.' MB.') !!};
    const tooLong = s => {!! json_encode($sw ? 'Video ni ndefu kuliko sekunde ' : 'This video is longer than ') !!} + s + {!! json_encode($sw ? ', kiwango cha akaunti hii.' : ' seconds, the most this account can post.') !!};
    const unreadable = {!! json_encode($sw
        ? 'Video hii haikusomeka. Ihifadhi kwenye simu kwanza (mfano "Pakua" au "Save to device" kwenye Google Photos), kisha uichague tena.'
        : 'This video could not be read. Save it to the phone first (for example "Download" or "Save to device" in Google Photos), then choose it again.') !!};
    let videoOk = false, copy = null;

    // The page keeps its own copy of the video the moment it is chosen. Videos picked from Google Photos or
    // other cloud galleries can change on the phone before "Schedule" is pressed; the browser then refuses
    // to send them (ERR_UPLOAD_FILE_CHANGED). The copy in memory cannot change.
    video.addEventListener('change', () => {
        videoOk = false; copy = null; vErr.hidden = true; preview.hidden = true;
        const file = video.files[0];
        if (!file) return update();
        if (file.size > maxBytes) { vErr.textContent = tooBig; vErr.hidden = false; return update(); }
        file.arrayBuffer().then(buf => {
            copy = new File([buf], file.name || 'video.mp4', { type: file.type || 'video/mp4' });
            preview.src = URL.createObjectURL(copy); preview.hidden = false;
            preview.onloadedmetadata = () => {
                if (maxSec && preview.duration > maxSec) { vErr.textContent = tooLong(maxSec); vErr.hidden = false; } else { videoOk = true; }
                update();
            };
        }).catch(() => { vErr.textContent = unreadable; vErr.hidden = false; update(); });
    });

    function update() {
        opts.hidden = !disclose.checked;
        const b = disclose.checked && branded.checked, y = disclose.checked && yours.checked;
        if (selfOnly) { selfOnly.disabled = b; selfOnly.title = b ? T.private : ''; if (b && privacy.value === 'SELF_ONLY') privacy.value = ''; }
        pNote.hidden = !b;
        branded.disabled = privacy.value === 'SELF_ONLY';
        branded.parentElement.title = branded.disabled ? T.private : T.need;
        labelNote.hidden = !(b || y);
        labelNote.textContent = b ? T.paid : T.promo;
        need.hidden = !(disclose.checked && !b && !y);
        declare.innerHTML = b ? T.agreeBoth : T.agreeMusic;
        const later = f.querySelector('input[name=when]:checked')?.value === 'later';
        at.hidden = !later; at.required = later;
        btn.disabled = !videoOk || !privacy.value || (disclose.checked && !b && !y) || !consent.checked || (later && !at.value);
    }
    [privacy, disclose, yours, branded, consent, at, ...f.querySelectorAll('input[name=when]')].forEach(el => el.addEventListener('change', update));
    at.addEventListener('input', update);
    // Send the copy with a progress bar. The answer is the next page (the workspace, or this form with
    // the reason it was refused), shown in place.
    const bar = $('up-bar'), fill = $('up-fill'), upNote = $('up-note');
    const label = btn.textContent;
    const failedMsg = {!! json_encode($sw ? 'Imeshindikana kutuma. Angalia intaneti kisha ujaribu tena.' : 'Sending failed. Check the internet and try again.') !!};
    f.addEventListener('submit', e => {
        if (!copy) return;   // no copy (very old browser): the normal form post
        e.preventDefault();
        const data = new FormData(f);
        data.set('video', copy, copy.name);
        btn.disabled = true; btn.textContent = {!! json_encode($sw ? 'Inapakia video…' : 'Uploading video…') !!};
        bar.hidden = false; upNote.hidden = true; fill.style.width = '0%';
        const xhr = new XMLHttpRequest();
        xhr.open('POST', f.action);
        xhr.upload.onprogress = ev => { if (ev.lengthComputable) fill.style.width = Math.round(ev.loaded / ev.total * 100) + '%'; };
        xhr.onload = () => {
            history.replaceState(null, '', xhr.responseURL || f.action);
            document.open(); document.write(xhr.responseText); document.close();
        };
        xhr.onerror = () => { bar.hidden = true; upNote.textContent = failedMsg; upNote.hidden = false; btn.textContent = label; update(); };
        xhr.send(data);
    });
    update();
})();
</script>
@endif
