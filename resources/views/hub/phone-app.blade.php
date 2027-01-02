{{-- The Android app: no form and no code, because people sign in with their phone number inside it. --}}
@if (\App\Models\Setting::enabled('rehopos_app'))
    <div class="col-md-6">
        <div class="hub-dl">
            <img src="/img/products/rehopos-logo.webp" alt="" width="56" height="56" class="mb-3">
            <h2>{{ $sw ? 'RehoPOS ya simu' : 'RehoPOS for phones' }}</h2>
            <p>{{ $sw ? 'Uza, stoo na risiti kwenye simu, bila internet.' : 'Sales, stock and receipts on your phone, with no internet.' }}</p>
            <p class="hub-meta mb-3">Android</p>
            <a class="btn btn-brand btn-lg w-100" href="{{ config('hub.rehopos_app_url') }}"><i class="fab fa-android me-2"></i>{{ $sw ? 'Pakua app' : 'Get the app' }}</a>
        </div>
    </div>
@endif