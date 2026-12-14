<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <h1><i class="fas fa-child me-2"></i>Reho Kids</h1>
        <p class="lead mt-3">{{ $sw ? 'Ingia kwa jina na PIN aliyokupa mzazi wako.' : 'Sign in with the username and PIN your parent gave you.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:480px">
        <div class="hub-dl">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <form method="POST" action="{{ $b }}/academy/kids" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="ku">{{ $sw ? 'Jina la kuingia' : 'Username' }}</label>
                <input id="ku" name="username" class="form-control mb-3" autocapitalize="none" autocomplete="username" value="{{ old('username') }}" required autofocus>
                <label class="form-label fw-semibold" for="kp">PIN</label>
                <input id="kp" name="pin" type="password" class="form-control mb-3 text-center fs-4" inputmode="numeric" autocomplete="current-password" maxlength="6" required>
                <button class="btn btn-brand btn-lg w-100">{{ $sw ? 'Ingia' : 'Sign in' }}</button>
            </form>
            <p class="small text-muted text-center mt-3 mb-0">{{ $sw ? 'Umesahau PIN? Mwombe mzazi wako aibadilishe kwenye akaunti yake.' : 'Forgot the PIN? Ask your parent to change it in their account.' }}</p>
        </div>
        <p class="text-center small mt-3"><a href="{{ $b }}/academy/account">{{ $sw ? 'Mzazi? Ingia hapa' : 'Parent? Sign in here' }}</a></p>
    </div>
</section>
