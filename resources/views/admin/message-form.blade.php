@extends('admin.layout')
@section('title', $m->exists ? 'Edit message' : 'New message')
@section('content')
<p class="small"><a href="/admin/messages">&larr; Messages</a></p>
<h1>{{ $m->exists ? 'Edit message' : 'New message' }}</h1>
<form class="a-card" method="post" action="{{ $m->exists ? '/admin/messages/'.$m->id : '/admin/messages' }}">@csrf
    <label for="title">Title (only you see it)</label>
    <input id="title" name="title" value="{{ old('title', $m->title) }}" maxlength="120" required>
    <label for="sms">SMS @if ($emailOn)<small class="muted">(leave empty to send by email only)</small>@endif</label>
    <textarea id="sms" name="sms_text" rows="6" maxlength="1000" @required(! $emailOn)>{{ old('sms_text', $m->sms_text) }}</textarea>
    <p class="small muted" id="sms-count">The stop line is added at the end: "{{ \App\Support\SmsText::stopLine('sw') }}" (Swahili members) or "{{ \App\Support\SmsText::stopLine('en') }}" (English members). The most is {{ $maxParts }} SMS.</p>
    @if ($emailOn || $m->hasEmail())
        <label for="es">Email subject <small class="muted">(leave subject and text empty to send by SMS only)</small></label>
        <input id="es" name="email_subject" value="{{ old('email_subject', $m->email_subject) }}" maxlength="150">
        <label for="eb">Email text</label>
        <textarea id="eb" name="email_body" rows="12" maxlength="20000">{{ old('email_body', $m->email_body) }}</textarea>
        <p class="small muted">**bold**, ## heading, - list, [link text](https://rehospace.com). The stop link is added by itself. Only members who confirmed their email get it.</p>
    @endif
    <fieldset class="a-checks mt">
        <legend>Who gets it <small class="muted">(no topic ticked = everyone)</small></legend>
        @foreach (\App\Models\Subscriber::TOPICS as $k => $l)
            <label><input type="checkbox" name="topics[]" value="{{ $k }}" @checked(in_array($k, old('topics', $m->topics ?? []), true))> {{ $l[1] }}</label>
        @endforeach
        <label><input type="checkbox" name="learners_only" value="1" @checked(old('learners_only', $m->learners_only))> Only people who joined as learners</label>
    </fieldset>
    <label for="lang">Language of the members</label>
    <select id="lang" name="lang">
        @foreach (['all' => 'Everyone', 'sw' => 'Swahili members', 'en' => 'English members'] as $k => $v)<option value="{{ $k }}" @selected(old('lang', $m->lang) === $k)>{{ $v }}</option>@endforeach
    </select>
    <button class="a-btn mt">Save and preview</button>
</form>
@push('scripts')
<script>
(function () {
    var ta = document.getElementById('sms'), out = document.getElementById('sms-count'), base = out.textContent;
    var gsm = /^[@£$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'()*+,\-.\/0-9:;<=>?¡A-ZÄÖÑÜ§¿a-zäöñüà^{}\\\[~\]|€]*$/;
    function count() {
        if (!ta.value.trim()) { out.textContent = base; return; }
        var t = ta.value.replace(/\s+$/, '') + "\n{{ \App\Support\SmsText::stopLine('sw') }}";
        var g = gsm.test(t), len = g ? t.length + (t.match(/[\^{}\\\[~\]|€]/g) || []).length : t.length;
        var parts = len <= (g ? 160 : 70) ? 1 : Math.ceil(len / (g ? 153 : 67));
        out.textContent = len + ' characters with the stop line = ' + parts + ' SMS' + (g ? '' : ' (special characters or emoji make each SMS shorter)') + '. ' + base;
    }
    ta.addEventListener('input', count); count();
})();
</script>
@endpush
@endsection
