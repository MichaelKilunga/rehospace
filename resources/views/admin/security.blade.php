@extends('admin.layout')
@section('title', 'Security')
@section('content')
<h1>Security</h1>

<section class="a-card">
    <h2><i class="fas fa-mobile-screen"></i> Authenticator app (2-step sign-in)</h2>
    @if ($enabled)
        <p><strong class="a-ok">ON.</strong> Every sign-in needs the password and a 6-digit code from the app (or an SMS code and the password).</p>
        <p class="muted small">Recovery codes left: <strong>{{ $recoveryLeft }}</strong> of 8. Each one works once if the phone is lost.</p>
        @if ($codes)
            <div class="a-note">
                <strong>Your recovery codes. Write them down or print them now — they will not be shown again.</strong>
                <pre class="a-codes">{{ implode("\n", $codes) }}</pre>
            </div>
        @endif
        <details class="mt"><summary>Make new recovery codes</summary>
            <form method="post" action="/admin/security/recovery-codes">@csrf
                <label for="rc-code">Code from the app</label>
                <input id="rc-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                <button class="a-btn sm mt">Make new codes</button>
            </form>
        </details>
        <details class="mt"><summary>Turn the authenticator app off</summary>
            <form method="post" action="/admin/security/totp/off">@csrf
                <label for="off-pass">Password</label>
                <input id="off-pass" name="password" type="password" autocomplete="current-password" required>
                <label for="off-code">Code from the app (or a recovery code)</label>
                <input id="off-code" name="code" autocomplete="one-time-code" maxlength="20" required>
                <button class="a-btn sm ghost mt">Turn off</button>
            </form>
        </details>
    @elseif (! $hasPassword)
        <p class="a-note">Set a <a href="/admin/password">password</a> first. The app code is asked together with the password.</p>
    @elseif ($setup)
        <ol id="setup">
            <li>Open Google Authenticator, Microsoft Authenticator or Authy on your phone and add an account.</li>
            <li>Scan this QR code, or type the key by hand.</li>
        </ol>
        <div id="qr" class="a-qr" data-uri="{{ $uri }}"></div>
        <p class="small">Key: <code class="a-secret">{{ trim(chunk_split($setup, 4, ' ')) }}</code></p>
        <form method="post" action="/admin/security/totp/on">@csrf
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
        <p><strong class="a-bad">OFF.</strong> Anyone who learns the password can sign in. Turn it on so a stolen password is not enough.</p>
        <form method="post" action="/admin/security/totp/start">@csrf<button class="a-btn">Set up the authenticator app</button></form>
    @endif
</section>

<section class="a-card">
    <h2><i class="fas fa-right-from-bracket"></i> Devices</h2>
    <p>A sign-in ends by itself after {{ config('hub.admin.session_hours') }} hours. If a phone or computer was lost, sign out everywhere and change the password.</p>
    <form method="post" action="/admin/security/sign-out-everywhere" data-confirm="Sign out every other device?">@csrf
        <button class="a-btn ghost">Sign out all other devices</button>
    </form>
    <p class="muted small mt">SMS on a sign-in from a new network: <strong>{{ $alertSms ? 'ON' : 'OFF' }}</strong> (switch on the Home page).</p>
    <p class="muted small"><a href="/admin/password">Change password</a></p>
</section>

<section class="a-card">
    <h2><i class="fas fa-clock-rotate-left"></i> Recent sign-ins and failed tries</h2>
    @php
        $labels = ['admin.signed_in' => 'Signed in', 'admin.password_wrong' => 'Wrong password', 'admin.second_step_wrong' => 'Wrong second step',
            'admin.password_locked' => 'Password sign-in locked (1 h)', 'admin.code_locked' => 'SMS code locked', 'admin.code_capped' => 'SMS code limit reached',
            'admin.recovery_code_used' => 'Recovery code used', 'admin.signed_out_everywhere' => 'Signed out everywhere', 'admin.totp_on' => 'App turned on', 'admin.totp_off' => 'App turned off'];
    @endphp
    @forelse ($events as $e)
        <div class="a-row">
            <span><strong>{{ $labels[$e->action] ?? $e->action }}</strong> <span class="a-chip">{{ $e->who() }}</span>
                <small class="muted">{{ $e->data['via'] ?? '' }}{{ ! empty($e->data['new_network']) ? ' · new network' : '' }} · network {{ substr((string) $e->ip_hash, 0, 6) }}</small>
            </span>
            <small class="muted a-nowrap">{{ $e->created_at?->timezone('Africa/Dar_es_Salaam')->format('d M H:i') }}</small>
        </div>
    @empty
        <p class="muted">Nothing yet.</p>
    @endforelse
</section>
@endsection
