@extends('admin.layout')
@section('title', 'Edit: '.$label)
@section('content')
<link rel="stylesheet" href="/js/codemirror/codemirror.css">
<style>
    .CodeMirror { height: 70vh; border: 1px solid #ddd; border-radius: 8px; font-size: 13px; }
    .a-diffline { font: 12px/1.5 ui-monospace, monospace; white-space: pre-wrap; word-break: break-all; margin: 0; }
</style>
<div class="a-head">
    <h1>{{ $label }} <small class="muted">{{ $lang === 'sw' ? 'Kiswahili' : 'English' }}</small></h1>
    <a class="a-link" href="{{ $publicUrl }}" target="_blank" rel="noopener">Live page <i class="fas fa-arrow-up-right-from-square"></i></a>
</div>
<p class="small"><a href="/admin/website">&larr; All pages</a>
    · Live: {{ $live ? 'version #'.$live->id.', '.$live->published_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i').' by '.$live->who() : 'the original page' }}
    @if ($hidden) · <strong class="a-bad">Hidden from visitors</strong>@endif
</p>

@if ($errs = session('check_errors'))
    <div class="a-alert bad"><strong>Problems that stop publishing:</strong><ul>@foreach ($errs as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
@if ($warns = session('check_warnings'))
    <div class="a-alert warn"><strong>Warnings:</strong><ul>@foreach ($warns as $w)<li>{{ $w }}</li>@endforeach</ul></div>
@endif

@if ($draft)
    <div class="a-alert warn">You are editing a <strong>draft</strong> (saved {{ $draft->updated_at->timezone('Africa/Dar_es_Salaam')->format('d M H:i') }} by {{ $draft->who() }}). Visitors still see the live page.
        <a class="a-btn sm ghost" href="/admin/website/preview/{{ $draft->id }}" target="_blank" rel="noopener">Preview the draft</a>
        <a class="a-btn sm ghost" href="/admin/website/diff/{{ $draft->id }}">What changed</a>
        @if ($canEdit)<form method="post" action="/admin/website/{{ $lang }}/{{ $page }}/discard" style="display:inline" data-confirm="Throw away this draft?">@csrf<button class="a-btn sm ghost">Throw away draft</button></form>@endif
    </div>
@endif

<form method="post" action="/admin/website/{{ $lang }}/{{ $page }}" class="a-card" id="editor-form">@csrf
    @if ($isPage)
        <label for="w-title">Title (Google and the browser tab)</label>
        <input id="w-title" name="title" maxlength="250" value="{{ old('title', $title) }}" @disabled(! $canEdit)>
        <label for="w-desc">Description (shown under the title on Google)</label>
        <textarea id="w-desc" name="description" rows="2" maxlength="400" @disabled(! $canEdit)>{{ old('description', $description) }}</textarea>
    @else
        <p class="muted small">This part is on every page. Words in double curly brackets, like <code>&#123;&#123;BASE&#125;&#125;</code> and <code>&#123;&#123;NAV_RESOURCES&#125;&#125;</code>, are filled in by the site: keep them.</p>
    @endif
    <label for="w-html">HTML</label>
    <textarea id="w-html" name="html" rows="30" spellcheck="false" @disabled(! $canEdit)>{{ old('html', $html) }}</textarea>
    @if ($canEdit)
        <label for="w-note">What did you change? (optional, kept in the history)</label>
        <input id="w-note" name="note" maxlength="200" value="{{ old('note') }}">
        @if (session('check_warnings') && ! session('check_errors'))
            <label class="a-check mt"><input type="checkbox" name="accept_warnings" value="1"> Publish anyway: I read the warnings</label>
        @endif
        <div class="a-actions mt">
            <button class="a-btn ghost" name="action" value="draft">Save draft</button>
            <button class="a-btn" name="action" value="publish">Publish</button>
        </div>
        <p class="muted small">Save draft first if you want to preview. Publishing runs checks: broken tags stop it; links to missing pages and removed placeholders ask you to confirm.</p>
    @endif
</form>

@if ($canHide && $canEdit)
<section class="a-card">
    <h2>Show or hide this page</h2>
    <form method="post" action="/admin/website/{{ $lang }}/{{ $page }}/hide">@csrf
        <input type="hidden" name="hide" value="{{ $hidden ? 0 : 1 }}">
        <button class="a-btn sm ghost">{{ $hidden ? 'Show this page again' : 'Hide this page (visitors get "page not found")' }}</button>
    </form>
</section>
@endif

<section class="a-card">
    <h2>History</h2>
    @forelse ($history as $v)
        <div class="a-row">
            <span>#{{ $v->id }} · {{ $v->published_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') }} · {{ $v->who() }}
                @if ($v->status === 'published')<span class="a-chip ok">Live</span>@endif
                @if ($v->note)<br><small class="muted">{{ $v->note }}</small>@endif</span>
            <span class="a-actions">
                <a class="a-link" href="/admin/website/preview/{{ $v->id }}" target="_blank" rel="noopener">Preview</a>
                <a class="a-link" href="/admin/website/diff/{{ $v->id }}">Compare</a>
                @if ($canEdit && $v->status !== 'published')
                    <form method="post" action="/admin/website/{{ $lang }}/{{ $page }}/restore" data-confirm="Make version #{{ $v->id }} live again?">@csrf<input type="hidden" name="version" value="{{ $v->id }}"><button class="a-link">Restore</button></form>
                @endif
            </span>
        </div>
    @empty
        <p class="muted">No changes yet: visitors see the original page.</p>
    @endforelse
    @if ($canEdit && $live)
        <form method="post" action="/admin/website/{{ $lang }}/{{ $page }}/restore" class="mt" data-confirm="Go back to the original page? (Your versions stay in the history.)">@csrf<input type="hidden" name="version" value="original"><button class="a-btn sm ghost">Go back to the original page</button></form>
    @endif
</section>
@endsection

@push('scripts')
<script src="/js/codemirror/codemirror.js?v={{ substr(md5_file(public_path('js/codemirror/codemirror.js')), 0, 8) }}"></script>
<script>
    (function () {
        var ta = document.getElementById('w-html');
        if (! ta || ! window.CodeMirror) return;
        var cm = CodeMirror.fromTextArea(ta, { mode: 'htmlmixed', lineNumbers: true, lineWrapping: true, matchTags: { bothTags: true },
            autoCloseTags: true, styleActiveLine: true, readOnly: ta.disabled ? 'nocursor' : false });
        var dirty = false;
        cm.on('change', function () { dirty = true; });
        document.getElementById('editor-form').addEventListener('submit', function () { dirty = false; cm.save(); });
        window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    })();
</script>
@endpush
