@extends('admin.layout')
@section('title', 'TikTok post')
@section('content')
<div class="a-card a-narrow">
    <h1><i class="fab fa-tiktok"></i> Sent to TikTok</h1>
    <p>Your video was sent to <strong>{{ $account->name }}</strong>. It may take a few minutes for the video to process and be visible on your profile.</p>
    <p class="a-status" id="st">Checking…</p>
    <p><a class="a-btn ghost" href="/admin/tiktok/post">Post another</a> <a class="a-link" href="/admin">Back</a></p>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const el = document.getElementById('st');
    const words = {
        PROCESSING_UPLOAD: 'TikTok is receiving the video…', PROCESSING_DOWNLOAD: 'TikTok is receiving the video…',
        SEND_TO_USER_INBOX: 'Sent to your TikTok inbox.', PUBLISH_COMPLETE: 'Posted. It is on your TikTok profile.', FAILED: 'TikTok could not post it'
    };
    let n = 0;
    async function check() {
        try {
            const r = await fetch(location.pathname, { headers: { Accept: 'application/json' } });
            const d = await r.json();
            el.textContent = (words[d.status] || d.status || 'Waiting for TikTok…') + (d.fail_reason ? ': ' + d.fail_reason : '');
            el.className = 'a-status ' + (d.status === 'PUBLISH_COMPLETE' ? 'ok' : (d.status === 'FAILED' || d.status === 'ERROR' ? 'bad' : ''));
            if (['PUBLISH_COMPLETE', 'FAILED', 'ERROR', 'SEND_TO_USER_INBOX'].includes(d.status)) return;
        } catch (e) { el.textContent = 'Waiting for TikTok…'; }
        if (++n < 60) setTimeout(check, 5000);
    }
    check();
})();
</script>
@endpush
