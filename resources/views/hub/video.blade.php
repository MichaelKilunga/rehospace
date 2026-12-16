{{-- A light picture; YouTube loads only when tapped (js/main.js). Without JavaScript it opens YouTube. Needs $id, $title, $sw. --}}
<a class="yt" href="{{ \App\Support\YouTube::watch($id) }}" target="_blank" rel="noopener" data-yt="{{ $id }}" data-title="{{ $title }}" aria-label="{{ ($sw ? 'Tazama video: ' : 'Watch the video: ').$title }}">
    <img src="{{ \App\Support\YouTube::picture($id) }}" width="480" height="360" loading="lazy" alt="">
    <span class="yt-play"><i class="fas fa-play"></i></span>
</a>
