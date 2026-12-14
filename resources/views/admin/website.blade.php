@extends('admin.layout')
@section('title', 'Website')
@section('content')
<div class="a-head"><h1>Website</h1><a class="a-link" href="/" target="_blank" rel="noopener">Open the site <i class="fas fa-arrow-up-right-from-square"></i></a></div>
<p class="muted small">Every public page in English and Kiswahili, plus the header (with the menu) and footer shared by all pages. Changes start as a draft: preview it, then publish. Every published copy is kept, so any change can be undone.</p>

@foreach (['en' => 'English', 'sw' => 'Kiswahili'] as $lang => $langName)
<section class="a-card">
    <h2>{{ $langName }}</h2>
    @foreach ($lang === 'en' ? $items : $swItems as $page => $label)
        @php($key = $lang.'/'.$page)
        <a class="a-row a-rowlink" href="/admin/website/{{ $lang }}/{{ $page }}">
            <span><strong>{{ $label }}</strong>
                <small class="muted">
                    @if (isset($live[$key])) Edited {{ $live[$key]->published_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }} by {{ $live[$key]->who() }}
                    @else Original page @endif
                </small></span>
            <span>
                @if (in_array($key, $hidden, true))<span class="a-chip off">Hidden</span>@endif
                @if (isset($drafts[$key]))<span class="a-chip warn">Draft</span>@endif
            </span>
        </a>
    @endforeach
</section>
@endforeach
@endsection
