<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/">{{ $sw ? 'Mwanzo' : 'Home' }}</a></li><li class="breadcrumb-item active" aria-current="page">Familia</li></ol></nav>
        <h1>{{ $sw ? 'Familia ya RehoSpace' : 'The RehoSpace Family' }}</h1>
        <p class="lead mt-3">{{ $sw ? 'Wateja, wanafunzi na marafiki wa RehoSpace: habari, ofa na mafunzo kwenye simu yako.' : 'Customers, learners and friends of RehoSpace: news, offers and learning on your phone.' }}</p>
    </div>
    @{{MOUNTAINS}}
</section>
<section class="section">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-user-plus me-2"></i>{{ $sw ? 'Jiunge' : 'Join' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Chagua mambo unayotaka kusikia: mifumo yetu, ofa, au mafunzo.' : 'Choose what you want to hear about: our systems, offers or learning.' }}</p>
                    <a class="btn btn-brand w-100" href="{{ $b }}/join">{{ $sw ? 'Jiunge sasa' : 'Join now' }}</a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-graduation-cap me-2"></i>{{ $sw ? 'Wanafunzi' : 'Learners' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Unajifunza programming? Pokea masomo na nafasi za field na internship.' : 'Learning to code? Get lessons and field and internship openings.' }}</p>
                    <a class="btn btn-outline-brand w-100" href="{{ $b }}/join?learner=1">{{ $sw ? 'Jiunge kama mwanafunzi' : 'Join as a learner' }}</a>
                </div>
            </div>
            <div class="col-md-6 col-lg-4">
                <div class="hub-dl">
                    <h2><i class="fas fa-user-check me-2"></i>{{ $sw ? 'Tayari umejiunga?' : 'Already a member?' }}</h2>
                    <p class="text-muted">{{ $sw ? 'Kubadilisha mambo unayopokea, jiunge tena kwa namba ileile. Kuacha kabisa:' : 'To change what you get, join again with the same number. To stop completely:' }}</p>
                    <a class="btn btn-outline-brand w-100" href="{{ $b }}/stop">{{ $sw ? 'Acha kupokea ujumbe' : 'Stop messages' }}</a>
                </div>
            </div>
        </div>
        <p class="text-center small text-muted mt-4 mb-0"><i class="fas fa-lock me-1"></i>{{ $sw ? 'Wafanyakazi wa RehoSpace:' : 'RehoSpace staff:' }} <a href="/admin/login">{{ $sw ? 'ingia hapa' : 'sign in here' }}</a></p>
    </div>
</section>
