<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Acha kupokea ujumbe' : 'Stop getting messages' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Andika namba uliyojiunga nayo. Tutakutumia code ya kuthibitisha ili mtu mwingine asikuondoe.' : 'Type the number you joined with. We text you a code so nobody else can remove you.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        <div class="hub-dl">
            @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
            <form method="POST" action="{{ $b }}/stop" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="sp">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label>
                <input id="sp" type="tel" name="phone" class="form-control mb-3 @error('phone') is-invalid @enderror" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" placeholder="0712 345 678">
                @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-brand btn-lg w-100" type="submit">{{ $sw ? 'Nitumie code' : 'Send me the code' }}</button>
            </form>
        </div>
    </div>
</section>
