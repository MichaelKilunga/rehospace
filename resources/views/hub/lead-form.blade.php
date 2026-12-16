{{-- A short "call me" form. Needs $sw, $source and $ask (the label of the message box). --}}
<form method="POST" action="/lead" class="hub-form" id="lead">@csrf
    @if (session('lead_ok'))<div class="alert alert-success">{{ session('lead_ok') }}</div>@endif
    <input type="hidden" name="source" value="{{ $source }}"><input type="hidden" name="lang" value="{{ $sw ? 'sw' : 'en' }}">
    @if (! empty($about))<input type="hidden" name="about" value="{{ $about }}">@endif
    @if (! empty($product))<input type="hidden" name="product" value="{{ $product }}">@endif
    <div class="d-none" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
    <label class="form-label" for="lf-n">{{ $sw ? 'Jina lako' : 'Your name' }}</label><input id="lf-n" name="name" maxlength="120" class="form-control mb-2" value="{{ old('name') }}" required>
    <label class="form-label" for="lf-b">{{ $sw ? 'Biashara au kampuni' : 'Business or company' }}</label><input id="lf-b" name="business" maxlength="120" class="form-control mb-2" value="{{ old('business') }}">
    <label class="form-label" for="lf-p">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label><input id="lf-p" name="phone" type="tel" inputmode="tel" maxlength="20" class="form-control mb-2" value="{{ old('phone') }}" required>
    @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
    <label class="form-label" for="lf-m">{{ $ask }}</label><textarea id="lf-m" name="message" rows="3" maxlength="1000" class="form-control mb-3" required>{{ old('message') }}</textarea>
    @if (! empty($result))<input type="hidden" name="result" value="">@endif
    <button class="btn btn-brand btn-lg w-100"><i class="fas fa-phone me-2"></i>{{ $sw ? 'Nipigieni' : 'Call me' }}</button>
</form>
