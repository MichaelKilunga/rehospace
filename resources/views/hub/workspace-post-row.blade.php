@php
    $colour = ['scheduled' => 'info', 'posting' => 'warning', 'processing' => 'warning', 'posted' => 'success', 'failed' => 'danger', 'cancelled' => 'secondary'];
    $privacy = $sw
        ? ['PUBLIC_TO_EVERYONE' => 'Kila mtu', 'MUTUAL_FOLLOW_FRIENDS' => 'Marafiki', 'FOLLOWER_OF_CREATOR' => 'Wafuasi', 'SELF_ONLY' => 'Mimi tu']
        : ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers', 'SELF_ONLY' => 'Only me'];
@endphp
<div class="hub-dl mb-2">
    <div class="d-flex flex-wrap justify-content-between gap-2">
        <div style="min-width:0">
            <div class="small text-muted">
                <i class="fab fa-tiktok"></i> {{ $p->account?->name }} ·
                {{ $p->publish_at->timezone('Africa/Dar_es_Salaam')->format('d/m/Y H:i') }} ·
                {{ $privacy[$p->settings['privacy_level'] ?? ''] ?? '' }}
            </div>
            <div class="text-break">{{ \Illuminate\Support\Str::limit($p->caption ?: ($sw ? '(bila maelezo)' : '(no caption)'), 140) }}</div>
            <span class="badge text-bg-{{ $colour[$p->status] ?? 'secondary' }}">{{ $p->statusLabel($sw) }}</span>
            @if ($p->status === 'failed' && $p->error)<div class="small text-danger mt-1">{{ $p->error }}</div>@endif
        </div>
        @if ($p->status === 'failed' && $p->media_path)
            <form method="POST" action="{{ $b }}/account/workspace/posts/{{ $p->id }}/retry">@csrf
                <button class="btn btn-sm btn-brand" type="submit"><i class="fas fa-rotate-right me-1"></i>{{ $sw ? 'Jaribu tena' : 'Try again' }}</button>
            </form>
        @endif
        @if ($p->status === 'scheduled')
            <form method="POST" action="{{ $b }}/account/workspace/posts/{{ $p->id }}/cancel" onsubmit="return confirm('{{ $sw ? 'Sitisha posti hii?' : 'Cancel this post?' }}')">@csrf
                <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $sw ? 'Sitisha' : 'Cancel' }}</button>
            </form>
        @endif
    </div>
</div>
