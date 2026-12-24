<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Ingia' : 'Sign in' }}</li></ol></nav>
        <h1>{{ $sw ? 'Ingia au jiunge' : 'Sign in or join' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Familia ya RehoSpace. Wateja, wanafunzi na marafiki wa RehoSpace: habari, ofa na mafunzo kwenye simu yako.' : 'The RehoSpace Family. Customers, learners and friends: news, offers and learning on your phone.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        @if (session('status'))<div class="alert alert-info">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
        <div class="row g-4 justify-content-center">
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-sign-in-alt me-2"></i>{{ $sw ? 'Ingia' : 'Sign in' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Kwa namba yako ya simu. Tutakutumia code kwa SMS.' : 'With your phone number. We will send you a code by SMS.' }}</p>
                    <form method="POST" action="{{ $b }}/familia/signin" class="hub-form">
                        @csrf
                        <label class="form-label fw-semibold" for="fp">{{ $sw ? 'Namba ya simu' : 'Phone number' }}</label>
                        <input id="fp" name="phone" type="tel" class="form-control mb-2" inputmode="tel" autocomplete="tel" placeholder="0712 345 678" value="{{ old('phone') }}" required>
                        @error('phone')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                        <button class="btn btn-brand w-100" type="submit">{{ $sw ? 'Nitumie code' : 'Send me a code' }}</button>
                    </form>
                </div>
            </div>
            @if ($joinOn)
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-user-plus me-2"></i>{{ $sw ? 'Jiunge' : 'Join' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Chagua mambo unayotaka kusikia: mifumo yetu, ofa, au mafunzo.' : 'Choose what you want to hear about: our systems, offers or learning.' }}</p>
                    <a class="btn btn-outline-brand w-100 mb-2" href="{{ $b }}/join">{{ $sw ? 'Jiunge sasa' : 'Join now' }}</a>
                    <a class="btn btn-outline-brand w-100" href="{{ $b }}/join?learner=1"><i class="fas fa-graduation-cap me-1"></i>{{ $sw ? 'Jiunge kama mwanafunzi' : 'Join as a learner' }}</a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-bell-slash me-2"></i>{{ $sw ? 'Acha ujumbe' : 'Stop messages' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Kubadilisha unachopokea, jiunge tena kwa namba ileile. Kuacha kabisa:' : 'To change what you get, join again with the same number. To stop completely:' }}</p>
                    <a class="btn btn-outline-brand w-100" href="{{ $b }}/stop">{{ $sw ? 'Acha kupokea ujumbe' : 'Stop messages' }}</a>
                </div>
            </div>
            @endif
        </div>
        @if (\App\Models\Setting::enabled('accounts'))
        <div class="hub-dl mt-4 text-center">
            <h2 class="h5"><i class="fas fa-user-circle me-2"></i>{{ $sw ? 'Mteja wa RehoSpace?' : 'A RehoSpace customer?' }}</h2>
            <p class="text-muted">{{ $sw ? 'Mifumo yako, malipo na Workspace yako viko kwenye akaunti yako ya RehoSpace.' : 'Your systems, payments and Workspace are in your RehoSpace account.' }}</p>
            <a class="btn btn-brand btn-lg" href="{{ $b }}/account">{{ $sw ? 'Fungua akaunti yangu' : 'Open my account' }}</a>
        </div>
        @endif
        <div class="hub-dl mt-4 text-center">
            <h2 class="h5">{{ $sw ? 'Unataka kuingia kwenye mfumo wako?' : 'Looking for your system\'s login?' }}</h2>
            <p class="text-muted">{{ $sw ? 'Kila mfumo una ukurasa wake wa kuingia. Chagua unaotumia:' : 'Each system has its own sign-in page. Choose the one you use:' }}</p>
            <div class="d-flex flex-wrap gap-2 justify-content-center">
                @foreach (['PillPointOne' => 'https://pillpointone.com/login', 'RehoPOS' => 'https://rehopos.com/login', 'DaycareMIS' => 'https://daycare.rehospace.com/login', 'PushSMS' => 'https://pushsms.rehospace.com/login'] as $app => $url)
                    <a class="btn btn-outline-brand" href="{{ $url }}">{{ $app }}</a>
                @endforeach
            </div>
        </div>
        <p class="text-center small text-muted mt-4 mb-0"><i class="fas fa-lock me-1"></i>{{ $sw ? 'Wafanyakazi wa RehoSpace:' : 'RehoSpace staff:' }} <a href="/admin/login">{{ $sw ? 'ingia hapa' : 'sign in here' }}</a></p>
    </div>
</section>
