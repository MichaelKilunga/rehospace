@extends('admin.layout')
@section('title', 'My account')
@section('content')
<h1>My account</h1>
<p class="muted small">{{ $u->name }} · {{ $u->role?->name }} · {{ $u->email }}{{ $u->phone ? ' · '.\App\Support\Phone::pretty($u->phone) : '' }}</p>

<section class="a-card">
    <h2><i class="fas fa-bell"></i> Hand-posting SMS</h2>
    @if (! $u->phone)
        <p class="muted">Ask the owner to add your phone number first.</p>
    @elseif ($u->role?->level('today') === 'none')
        <p class="muted">Your role does not include Today (hand-posting).</p>
    @else
        <p>Get an SMS when a post is ready to post by hand: <strong>{{ $u->sms_hand_posting ? 'ON' : 'OFF' }}</strong></p>
        <form method="post" action="/admin/me/hand-posting">@csrf
            <input type="hidden" name="on" value="{{ $u->sms_hand_posting ? 0 : 1 }}">
            <button class="a-btn sm {{ $u->sms_hand_posting ? 'ghost' : '' }}">{{ $u->sms_hand_posting ? 'Turn off' : 'Turn on' }}</button>
        </form>
    @endif
</section>

<section class="a-card">
    <h2><i class="fas fa-mobile-screen"></i> Authenticator app (2-step sign-in)</h2>
    @if ($u->hasTotp())
        <p><strong class="a-ok">ON.</strong> Every sign-in needs your password and a 6-digit code from the app (or an SMS code and your password).</p>
        <p class="muted small">Recovery codes left: <strong>{{ $recoveryLeft }}</strong> of 8.</p>
        @if ($codes)
            <div class="a-note">
                <strong>Your recovery codes. Write them down now — they will not be shown again.</strong>
                <pre class="a-codes">{{ implode("\n", $codes) }}</pre>
            </div>
        @endif
        @unless ($u->role?->require_totp)
            <details class="mt"><summary>Turn the authenticator app off</summary>
                <form method="post" action="/admin/me/totp/off">@csrf
                    <label for="off-pass">Password</label>
                    <input id="off-pass" name="password" type="password" autocomplete="current-password" required>
                    <label for="off-code">Code from the app (or a recovery code)</label>
                    <input id="off-code" name="code" autocomplete="one-time-code" maxlength="20" required>
                    <button class="a-btn sm ghost mt">Turn off</button>
                </form>
            </details>
        @endunless
    @elseif ($setup)
        <ol id="setup">
            <li>Open Google Authenticator, Microsoft Authenticator or Authy on your phone and add an account.</li>
            <li>Scan this QR code, or type the key by hand.</li>
        </ol>
        <div id="qr" class="a-qr" data-uri="{{ $uri }}"></div>
        <p class="small">Key: <code class="a-secret">{{ trim(chunk_split($setup, 4, ' ')) }}</code></p>
        <form method="post" action="/admin/me/totp/on">@csrf
            <label for="on-code">The 6-digit code the app shows now</label>
            <input id="on-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
            <label for="on-pass">Your password</label>
            <input id="on-pass" name="password" type="password" autocomplete="current-password" required>
            <button class="a-btn mt">Turn on</button>
        </form>
        <script src="/js/qrcode.min.js"></script>
        <script>
            (function () { var el = document.getElementById('qr'); if (window.QRCode) new QRCode(el, { text: el.dataset.uri, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M }); })();
        </script>
    @else
        <p><strong class="a-bad">OFF.</strong>{{ $u->role?->require_totp ? ' Your role needs it: set it up to continue.' : ' Turn it on so a stolen password is not enough.' }}</p>
        <form method="post" action="/admin/me/totp/start">@csrf<button class="a-btn">Set up the authenticator app</button></form>
    @endif
</section>

<section class="a-card">
    <h2><i class="fas fa-key"></i> Change password</h2>
    <form method="post" action="/admin/me/password">@csrf
        <label for="cur">Current password</label>
        <input id="cur" name="current" type="password" autocomplete="current-password" required>
        <label for="new">New password (10 characters or more)</label>
        <input id="new" name="password" type="password" autocomplete="new-password" minlength="10" required>
        <label for="new2">New password again</label>
        <input id="new2" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required>
        <button class="a-btn mt">Save password</button>
    </form>
</section>
@endsection
