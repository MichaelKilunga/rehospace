@extends('admin.layout')
@section('title', 'Kumbukumbu')
@section('content')
<h1>Kumbukumbu</h1>
<nav class="a-pills">
    <a href="/admin/audit" @class(['on' => ! request('kind')])>Zote</a>
    @foreach ($kinds as $k)<a href="/admin/audit?kind={{ $k }}" @class(['on' => request('kind') === $k])>{{ $k }}</a>@endforeach
</nav>
<section class="a-card">
    @forelse ($logs as $log)
        <div class="a-row">
            <span><strong>{{ $log->action }}</strong>{{ $log->subject ? ' · '.$log->subject : '' }}
                @if ($log->data)<small class="muted">{{ \Illuminate\Support\Str::limit(json_encode($log->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 160) }}</small>@endif
            </span>
            <small class="muted a-nowrap">{{ $log->created_at?->timezone('Africa/Dar_es_Salaam')->format('d M H:i') }}</small>
        </div>
    @empty
        <p class="muted">Hakuna kumbukumbu.</p>
    @endforelse
</section>
{{ $logs->links('admin.pages') }}
@endsection
