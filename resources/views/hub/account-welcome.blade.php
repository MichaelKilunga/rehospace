<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero tight">
    <div class="container">
        <h1>{{ $sw ? 'Karibu RehoSpace!' : 'Welcome to RehoSpace!' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Akaunti yako iko tayari. Tuambie jina lako tukutambue.' : 'Your account is ready. Tell us your name so we know you.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        <div class="hub-dl">
            <form method="POST" action="{{ $b }}/account/welcome" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="wn">{{ $sw ? 'Jina lako' : 'Your name' }}</label>
                <input id="wn" name="name" class="form-control form-control-lg mb-2" autocomplete="name" value="{{ old('name', $customer->name) }}" required autofocus>
                @error('name')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <label class="form-label fw-semibold mt-2" for="wb">{{ $sw ? 'Jina la biashara (si lazima)' : 'Business name (optional)' }}</label>
                <input id="wb" name="business_name" class="form-control form-control-lg mb-3" autocomplete="organization" value="{{ old('business_name', $customer->business_name) }}">
                <button class="btn btn-brand btn-lg w-100" type="submit">{{ $sw ? 'Endelea' : 'Continue' }}</button>
            </form>
        </div>
    </div>
</section>
