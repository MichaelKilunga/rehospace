@extends('admin.layout')
@section('title', 'Leo')
@section('content')
@php
    $icons = ['facebook' => 'fab fa-facebook', 'instagram' => 'fab fa-instagram', 'threads' => 'fab fa-threads', 'linkedin' => 'fab fa-linkedin',
        'pinterest' => 'fab fa-pinterest', 'tiktok' => 'fab fa-tiktok', 'whatsapp' => 'fab fa-whatsapp'];
    $words = ['pending' => 'Inasubiri', 'posting' => 'Inapostiwa', 'posted' => 'Imepostiwa', 'manual' => 'Posti kwa mkono',
        'held' => 'Imesimamishwa', 'failed' => 'Imeshindikana', 'skipped' => 'Imerukwa'];
@endphp
<h1>Machapisho</h1>
@if (! \App\Models\Setting::enabled('poster'))
    <div class="a-alert bad">Auto-poster imezimwa. Iwashe kwenye <a href="/admin">Swichi</a> ili machapisho yatoke kwa wakati.</div>
@endif
@forelse ($posts as $post)
    <section class="a-card">
        <h2>{{ $post->code }} · {{ $post->title }}</h2>
        <p class="muted small">{{ $post->publish_at?->timezone('Africa/Dar_es_Salaam')->format('D d M, H:i') }} · <a href="{{ $post->shareUrl() }}" target="_blank" rel="noopener">{{ preg_replace('#^https?://#', '', $post->shareUrl()) }}</a></p>
        @foreach ($post->targets as $t)
            <div class="a-target">
                <div class="a-row">
                    <span><i class="{{ $icons[$t->platform] ?? 'fas fa-share' }}"></i> {{ ucfirst($t->platform) }}
                        <small class="{{ in_array($t->status, ['failed', 'held'], true) ? 'bad' : ($t->status === 'posted' ? 'ok' : 'muted') }}">{{ $words[$t->status] ?? $t->status }}{{ $t->error ? ': '.$t->error : '' }}</small></span>
                    <span class="a-actions">
                        @if ($t->permalink)<a href="{{ $t->permalink }}" target="_blank" rel="noopener" class="a-link">Ona</a>@endif
                        @if (in_array($t->status, ['failed', 'held'], true))
                            <form method="post" action="/admin/targets/{{ $t->id }}/retry">@csrf<button class="a-btn sm ghost">Jaribu tena</button></form>
                        @endif
                    </span>
                </div>
                @if (in_array($t->status, ['manual', 'failed', 'held'], true))
                    <div class="a-manual">
                        @if ($m = $media[$t->id])
                            <a class="a-btn sm ghost" href="{{ $m['url'] }}" download>{{ $m['kind'] === 'video' ? 'Pakua video' : 'Pakua picha' }}</a>
                        @endif
                        <button type="button" class="a-btn sm ghost" data-copy="cap-{{ $t->id }}">Nakili maelezo</button>
                        <form method="post" action="/admin/targets/{{ $t->id }}/done">@csrf<button class="a-btn sm">Nimeposti</button></form>
                        @if ($t->platform === 'whatsapp' && config('hub.whatsapp_channel'))
                            <a class="a-link small" href="{{ config('hub.whatsapp_channel') }}" target="_blank" rel="noopener">Fungua Channel</a>
                        @endif
                        <textarea id="cap-{{ $t->id }}" readonly rows="3">{{ $captions[$t->id] }}</textarea>
                    </div>
                @endif
            </div>
        @endforeach
    </section>
@empty
    <div class="a-card"><p class="muted">Hakuna machapisho ya siku hizi bado.</p></div>
@endforelse
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', async () => {
    const t = document.getElementById(b.dataset.copy);
    try { await navigator.clipboard.writeText(t.value); } catch (e) { t.select(); document.execCommand('copy'); }
    const old = b.textContent; b.textContent = 'Imenakiliwa ✓'; setTimeout(() => b.textContent = old, 1800);
}));
</script>
@endpush
