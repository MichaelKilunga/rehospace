<div class="hub-follow">
    <h3>{{ $sw ? 'Fuatilia RehoSpace' : 'Follow RehoSpace' }}</h3>
    <div class="hub-follow-links">
        @foreach (config('site.social') as $key => [$label, $icon, $url])
            <a href="{{ $url }}" target="_blank" rel="noopener me" class="hub-follow-{{ $key }}"><i class="{{ $icon }}"></i><span>{{ $label }}</span></a>
        @endforeach
    </div>
</div>
