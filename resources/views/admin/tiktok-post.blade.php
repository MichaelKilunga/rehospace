@extends('admin.layout')
@section('title', 'Post to TikTok')
@section('content')
@php
    $labels = ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers', 'SELF_ONLY' => 'Only me'];
    $music = '<a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener">Music Usage Confirmation</a>';
    $bc = '<a href="https://www.tiktok.com/legal/page/global/bc-policy/en" target="_blank" rel="noopener">Branded Content Policy</a>';
@endphp
<div class="a-card">
    <h1><i class="fab fa-tiktok"></i> Post to TikTok</h1>

    <div class="a-creator">
        @if (! empty($creator['creator_avatar_url']))<img src="{{ $creator['creator_avatar_url'] }}" alt="" width="44" height="44">@endif
        <div>Posting to <strong>{{ $creator['creator_nickname'] ?? $account->name }}</strong>
            @if (! empty($creator['creator_username']))<span class="muted">&#64;{{ $creator['creator_username'] }}</span>@endif</div>
    </div>
    @if ($mode === 'sandbox')<p class="a-note">Test mode (TikTok sandbox): posts are visible only to you.</p>@endif

    @if ($blocked)
        <div class="a-alert bad">{{ $blocked }}</div>
    @else
    <form method="post" action="/admin/tiktok/post" enctype="multipart/form-data" id="tt-form">@csrf
        @if ($target)
            <input type="hidden" name="target" value="{{ $target->id }}">
            <p class="muted small">Post {{ $target->post->code }}: once TikTok takes it, it is marked as posted on the Today page.</p>
        @endif
        @if ($serverVideo)
            <label for="video">Video: the one ready for {{ $target->post->code }} (or choose another below)</label>
            <input type="file" id="video" name="video" accept="video/mp4,video/quicktime,video/webm">
            <video id="preview" class="a-preview" controls playsinline src="{{ $serverVideo }}" data-server="{{ $serverVideo }}"></video>
        @else
            <label for="video">Video (MP4, MOV or WebM, up to {{ $maxMb }} MB)</label>
            <input type="file" id="video" name="video" accept="video/mp4,video/quicktime,video/webm" required>
            <video id="preview" class="a-preview" controls playsinline hidden></video>
        @endif
        <p id="video-error" class="a-err" hidden></p>

        <label for="title">Caption</label>
        <textarea id="title" name="title" rows="4" maxlength="2200" placeholder="Write a caption and #hashtags">{{ old('title', $title) }}</textarea>

        <label for="privacy">Who can view this video</label>
        <select id="privacy" name="privacy_level" required>
            <option value="" selected disabled>Choose who can see this</option>
            @foreach ($creator['privacy_level_options'] ?? [] as $opt)
                <option value="{{ $opt }}" @selected(old('privacy_level') === $opt)>{{ $labels[$opt] ?? $opt }}</option>
            @endforeach
        </select>
        <p id="privacy-note" class="muted small" hidden>Branded content visibility cannot be set to private.</p>

        <fieldset class="a-checks">
            <legend>Allow users to</legend>
            <label class="{{ ! empty($creator['comment_disabled']) ? 'off' : '' }}"><input type="checkbox" name="allow_comment" value="1" @disabled(! empty($creator['comment_disabled'])) @checked(old('allow_comment'))> Comment</label>
            <label class="{{ ! empty($creator['duet_disabled']) ? 'off' : '' }}"><input type="checkbox" name="allow_duet" value="1" @disabled(! empty($creator['duet_disabled'])) @checked(old('allow_duet'))> Duet</label>
            <label class="{{ ! empty($creator['stitch_disabled']) ? 'off' : '' }}"><input type="checkbox" name="allow_stitch" value="1" @disabled(! empty($creator['stitch_disabled'])) @checked(old('allow_stitch'))> Stitch</label>
        </fieldset>

        <fieldset class="a-checks">
            <legend>Disclose video content</legend>
            <label class="a-toggle"><input type="checkbox" id="disclose" name="disclose" value="1" @checked(old('disclose'))> Turn on to disclose that this video promotes goods or services in exchange for something of value.</label>
            <div id="disclose-opts" hidden>
                <label title="You need to indicate if your content promotes yourself, a third party, or both."><input type="checkbox" id="your-brand" name="your_brand" value="1" @checked(old('your_brand'))> Your brand <small class="muted">You are promoting yourself or your own business.</small></label>
                <label title="You need to indicate if your content promotes yourself, a third party, or both."><input type="checkbox" id="branded" name="branded_content" value="1" @checked(old('branded_content'))> Branded content <small class="muted">You are promoting another brand or a third party.</small></label>
                <p id="label-note" class="a-note" hidden></p>
                <p id="disclose-need" class="muted small" hidden>You need to indicate if your content promotes yourself, a third party, or both.</p>
            </div>
        </fieldset>

        <p class="a-declare" id="declare">By posting, you agree to TikTok's {!! $music !!}.</p>
        <button class="a-btn wide" id="post-btn" disabled>Post to TikTok</button>
        <p class="muted small">After you post, it may take a few minutes for the video to process and be visible on your profile.</p>
    </form>
    @endif
</div>
@endsection

@push('scripts')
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
    const selfOnly = privacy.querySelector('option[value="SELF_ONLY"]');
    const music = {!! json_encode($music) !!}, bc = {!! json_encode($bc) !!};
    let videoOk = false;

    const checkLength = () => {
        if (maxSec && preview.duration > maxSec) { vErr.textContent = 'This video is longer than ' + maxSec + ' seconds, the most this account can post.'; vErr.hidden = false; }
        else { videoOk = true; }
        update();
    };
    const server = preview.dataset.server;
    if (server) { preview.onloadedmetadata = checkLength; if (preview.readyState >= 1) checkLength(); }
    video.addEventListener('change', () => {
        videoOk = false; vErr.hidden = true; preview.hidden = true;
        const file = video.files[0];
        if (!file) {
            if (server) { preview.onloadedmetadata = checkLength; preview.src = server; preview.hidden = false; }
            return update();
        }
        if (file.size > maxBytes) { vErr.textContent = 'This video is larger than {{ $maxMb }} MB.'; vErr.hidden = false; return update(); }
        preview.onloadedmetadata = checkLength;
        preview.src = URL.createObjectURL(file); preview.hidden = false;
    });

    function update() {
        opts.hidden = !disclose.checked;
        const b = disclose.checked && branded.checked, y = disclose.checked && yours.checked;
        if (selfOnly) {
            selfOnly.disabled = b;
            selfOnly.title = b ? 'Branded content visibility cannot be set to private.' : '';
            if (b && privacy.value === 'SELF_ONLY') privacy.value = '';
        }
        pNote.hidden = !b;
        branded.disabled = privacy.value === 'SELF_ONLY';
        branded.parentElement.title = branded.disabled ? 'Branded content visibility cannot be set to private.' : 'You need to indicate if your content promotes yourself, a third party, or both.';
        labelNote.hidden = !(b || y);
        labelNote.textContent = b ? "Your video will be labeled as 'Paid partnership'" : "Your video will be labeled as 'Promotional content'";
        need.hidden = !(disclose.checked && !b && !y);
        declare.innerHTML = b ? "By posting, you agree to TikTok's " + bc + ' and ' + music + '.' : "By posting, you agree to TikTok's " + music + '.';
        btn.disabled = !videoOk || !privacy.value || (disclose.checked && !b && !y);
    }
    [privacy, disclose, yours, branded].forEach(el => el.addEventListener('change', update));
    f.addEventListener('submit', () => { btn.disabled = true; btn.textContent = 'Uploading to TikTok…'; });
    update();
})();
</script>
@endpush
