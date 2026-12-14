<link href="/css/hub.css?v={{ substr(md5_file(public_path('css/hub.css')), 0, 8) }}" rel="stylesheet">
@php $b = $sw ? '/sw' : ''; @endphp
<section class="page-hero py-4">
    <div class="container">
        <nav aria-label="breadcrumb"><ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ $b }}/familia">{{ $sw ? 'Maktaba yangu' : 'My library' }}</a></li><li class="breadcrumb-item active" aria-current="page">{{ $p->title($sw) }}</li></ol></nav>
        <h1 class="h3">{{ $p->title($sw) }}</h1>
    </div>
</section>
<section class="section pt-3">
    <div class="container" style="max-width:900px">
        <div class="hub-reader-bar">
            <button type="button" class="btn btn-outline-brand btn-sm" data-zoom="-1" aria-label="{{ $sw ? 'Punguza' : 'Smaller' }}"><i class="fas fa-search-minus"></i></button>
            <button type="button" class="btn btn-outline-brand btn-sm" data-zoom="1" aria-label="{{ $sw ? 'Ongeza' : 'Bigger' }}"><i class="fas fa-search-plus"></i></button>
            <span id="rd-count" class="small text-muted ms-2"></span>
            @if ($canDownload)
                <a class="btn btn-brand btn-sm ms-auto" href="{{ $b }}/store/{{ $p->slug }}/download"><i class="fas fa-download me-1"></i>{{ $sw ? 'Pakua' : 'Download' }}</a>
            @endif
        </div>
        <div id="rd" class="hub-reader" data-src="/store/{{ $p->slug }}/read/file">
            <p class="text-center text-muted py-5" id="rd-wait"><span class="spinner-border spinner-border-sm me-2"></span>{{ $sw ? 'Inafungua kitabu...' : 'Opening the book...' }}</p>
        </div>
        <p class="small text-muted text-center mt-3 mb-0">{{ $sw ? 'Nakala hii ni yako binafsi. Usiisambaze.' : 'This copy is personal to you. Please do not share it.' }}</p>
    </div>
</section>
<style>
.hub-reader-bar{display:flex;align-items:center;gap:.4rem;position:sticky;top:76px;z-index:5;background:#fff;padding:.5rem;border-radius:12px;box-shadow:0 4px 14px rgba(59,29,110,.08);margin-bottom:1rem}
.hub-reader canvas{display:block;width:100%;height:auto;margin:0 auto 1rem;box-shadow:0 4px 18px rgba(59,29,110,.12);border-radius:4px;background:#fff;user-select:none;-webkit-user-select:none}
.hub-reader{min-height:60vh}
</style>
<script src="/js/pdfjs/pdf.min.js"></script>
<script>
(function () {
    var box = document.getElementById('rd'), count = document.getElementById('rd-count');
    if (!box || !window.pdfjsLib) return;
    pdfjsLib.GlobalWorkerOptions.workerSrc = '/js/pdfjs/pdf.worker.min.js';
    var zoom = 1, doc = null, canvases = [];
    box.addEventListener('contextmenu', function (e) { e.preventDefault(); });

    function draw(canvas) {
        var n = +canvas.dataset.page;
        doc.getPage(n).then(function (page) {
            var base = page.getViewport({scale: 1});
            var width = box.clientWidth * zoom;
            var scale = (width / base.width) * (window.devicePixelRatio || 1);
            var vp = page.getViewport({scale: scale});
            canvas.width = vp.width; canvas.height = vp.height;
            canvas.style.width = (zoom * 100) + '%';
            page.render({canvasContext: canvas.getContext('2d'), viewport: vp});
            canvas.dataset.done = zoom;
        });
    }
    var seen = new IntersectionObserver(function (items) {
        items.forEach(function (it) {
            if (it.isIntersecting && it.target.dataset.done != zoom) draw(it.target);
        });
    }, {rootMargin: '600px 0px'});

    pdfjsLib.getDocument({url: box.dataset.src, httpHeaders: {'X-Reader': '1'}, withCredentials: true,
        disableRange: true, disableStream: true, isEvalSupported: false}).promise.then(function (pdf) {
        doc = pdf;
        document.getElementById('rd-wait').remove();
        count.textContent = pdf.numPages + ' {{ $sw ? 'kurasa' : 'pages' }}';
        for (var i = 1; i <= pdf.numPages; i++) {
            var c = document.createElement('canvas');
            c.dataset.page = i; c.width = 600; c.height = 850;
            box.appendChild(c); canvases.push(c); seen.observe(c);
        }
    }).catch(function () {
        document.getElementById('rd-wait').textContent = '{{ $sw ? 'Kitabu hakikufunguka. Jaribu tena baadaye.' : 'The book could not open. Please try again later.' }}';
    });

    document.querySelectorAll('[data-zoom]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            zoom = Math.min(2, Math.max(1, zoom + (+btn.dataset.zoom) * 0.25));
            box.style.overflowX = zoom > 1 ? 'auto' : '';
            canvases.forEach(function (c) { var r = c.getBoundingClientRect(); if (r.bottom > -600 && r.top < innerHeight + 600) draw(c); });
        });
    });
})();
</script>
