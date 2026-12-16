<section class="page-hero">
    <div class="container">
        <h1>{{ $sw ? 'Zana za bure kwa biashara yako' : 'Free tools for your business' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Hakuna kujisajili. Fungua, jaza, pata jibu.' : 'No sign-up. Open, fill in, get the answer.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container" style="max-width:960px">
        <div class="pick-grid">
            @foreach ($tools as $x)
                <a href="{{ $sw ? '/sw/zana/'.$x[1] : '/tools/'.$x[0] }}"><i class="fas {{ $x[2] }}"></i><span>{{ $x[$lang]['name'] }}<small>{{ $x[$lang]['for'] }}</small></span></a>
            @endforeach
        </div>
        @{{PAY_BAND}}
    </div>
</section>
