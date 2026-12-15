<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item"><a href="{{ $b }}/products">{{ $sw ? 'Bidhaa' : 'Products' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $sw ? 'Vifaa' : 'Kits' }}</li></ol></nav>
        <h1>{{ $sw ? 'Vifaa vikiwa tayari na mfumo' : 'Equipment with the system ready' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Tunaleta vifaa, tunafunga mfumo na tunakufundisha wewe na wafanyakazi wako.' : 'We bring the equipment, install the system and train you and your staff.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-4">
            @forelse ($kits as $k)
                <div class="col-md-6"><div class="hub-dl h-100">
                    <h2 class="h4">{{ $k->title($sw) }}</h2>
                    <ul class="mb-2">@foreach ($k->items($sw) as $i)<li>{{ $i }}</li>@endforeach</ul>
                    @if ($k->stock === 0)<p class="small text-muted mb-0">{{ $sw ? 'Kwa sasa vimeisha. Agiza, tukutafutie.' : 'Out of stock now. Ask and we will get it.' }}</p>@endif
                </div></div>
            @empty
                <div class="col-12"><p>{{ $sw ? 'Tuambie unachohitaji, tutakupigia.' : 'Tell us what you need and we will call you.' }}</p></div>
            @endforelse
        </div>
        <div class="hub-dl mt-4" style="max-width:640px"><h2 class="h4">{{ $sw ? 'Uliza bei' : 'Ask for the price' }}</h2>
            @include('hub.lead-form', ['source' => 'kit', 'ask' => $sw ? 'Unahitaji vifaa gani, na ni biashara ya aina gani?' : 'Which equipment do you need, and for what kind of business?'])</div>
    </div>
</section>
