<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Taarifa zangu' : 'My details' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Namba ya simu ndiyo akaunti yako: ' : 'Your phone number is your account: ' }}{{ \App\Support\Phone::pretty($customer->phone) }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:520px">
        @if (session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
        <div class="hub-dl">
            <form method="POST" action="{{ $b }}/account/details" class="hub-form">
                @csrf
                <label class="form-label fw-semibold" for="dn">{{ $sw ? 'Jina lako' : 'Your name' }}</label>
                <input id="dn" name="name" class="form-control mb-2" autocomplete="name" value="{{ old('name', $customer->name) }}">
                @error('name')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <label class="form-label fw-semibold mt-2" for="db">{{ $sw ? 'Jina la biashara' : 'Business name' }}</label>
                <input id="db" name="business_name" class="form-control mb-2" autocomplete="organization" value="{{ old('business_name', $customer->business_name) }}">
                <label class="form-label fw-semibold mt-2" for="de">{{ $sw ? 'Barua pepe (si lazima)' : 'Email (optional)' }}</label>
                <input id="de" name="email" type="email" class="form-control mb-2" autocomplete="email" value="{{ old('email', $customer->email) }}">
                @error('email')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <label class="form-label fw-semibold mt-2" for="dl">{{ $sw ? 'Lugha' : 'Language' }}</label>
                <select id="dl" name="lang" class="form-select mb-3">
                    <option value="sw" @selected(old('lang', $customer->lang) === 'sw')>Kiswahili</option>
                    <option value="en" @selected(old('lang', $customer->lang) === 'en')>English</option>
                </select>

                <div class="form-check mt-2">
                    <input type="hidden" name="reminders" value="0">
                    <input class="form-check-input" type="checkbox" id="dr" name="reminders" value="1" @checked(! $customer->reminders_off)>
                    <label class="form-check-label" for="dr">{{ $sw ? 'Nikumbushe kwa SMS kifurushi changu kinapokaribia kuisha' : 'Remind me by SMS before my plan ends' }}</label>
                </div>
                <div class="form-check mt-2">
                    <input type="hidden" name="offers_sms" value="0">
                    <input class="form-check-input" type="checkbox" id="do" name="offers_sms" value="1" @checked(! $customer->offers_sms_off)>
                    <label class="form-check-label" for="do">{{ $sw ? 'Nitumie ofa na punguzo kwa SMS' : 'Send me offers and discounts by SMS' }}</label>
                </div>
                <div class="form-check mt-2">
                    <input type="hidden" name="whatsapp" value="0">
                    <input class="form-check-input" type="checkbox" id="dw" name="whatsapp" value="1" @checked($customer->whatsapp_ok)>
                    <label class="form-check-label" for="dw">{{ $sw ? 'Nitumie ofa kwa WhatsApp pia' : 'Send me offers on WhatsApp too' }}</label>
                </div>
                <h2 class="h6 mt-4">{{ $customer->hasPassword() ? ($sw ? 'Badilisha nenosiri' : 'Change password') : ($sw ? 'Weka nenosiri (si lazima)' : 'Set a password (optional)') }}</h2>
                <p class="small text-muted">{{ $sw ? 'Ukiweka barua pepe na nenosiri, unaweza kuingia bila code ya SMS. Acha wazi kama hutaki kubadilisha.' : 'With an email and a password you can sign in without an SMS code. Leave empty to keep it as it is.' }}</p>
                <input name="password" type="password" class="form-control mb-2" autocomplete="new-password" placeholder="{{ $sw ? 'Nenosiri jipya (herufi 8 au zaidi)' : 'New password (8 characters or more)' }}">
                <input name="password_confirmation" type="password" class="form-control mb-2" autocomplete="new-password" placeholder="{{ $sw ? 'Andika tena nenosiri' : 'Type the password again' }}">
                @error('password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                <button class="btn btn-brand btn-lg w-100 mt-3" type="submit">{{ $sw ? 'Hifadhi' : 'Save' }}</button>
            </form>
            @if ($customer->hide_more)
                <form method="POST" action="{{ $b }}/account/more?show=1" class="text-center mt-3">@csrf<button class="btn btn-link btn-sm p-0" type="submit">{{ $sw ? 'Onyesha tena "Zaidi kutoka RehoSpace"' : 'Show "More from RehoSpace" again' }}</button></form>
            @endif
            <p class="text-center small mt-3 mb-0"><a href="{{ $b }}/account">{{ $sw ? 'Rudi kwenye akaunti' : 'Back to my account' }}</a></p>
        </div>
    </div>
</section>
