<div class="a-two">
    <div><label for="c-title">Title</label><input id="c-title" name="title" maxlength="160" required value="{{ old('title', $c->title) }}"></div>
    <div><label for="c-lang">Language of the course</label>
        <select id="c-lang" name="lang">@foreach (['sw' => 'Kiswahili', 'en' => 'English'] as $k => $v)<option value="{{ $k }}" @selected(old('lang', $c->lang ?? 'sw') === $k)>{{ $v }}</option>@endforeach</select></div>
</div>
<label for="c-summary">Short description (shown on the course list and Google)</label>
<input id="c-summary" name="summary" maxlength="300" value="{{ old('summary', $c->summary) }}">
<div class="a-two">
    <div><label for="c-level">For learners at level</label>
        <select id="c-level" name="level"><option value="">Any level</option>@foreach ($levels as $k => $v)<option value="{{ $k }}" @selected(old('level', $c->level) === $k)>{{ $v[1] }}</option>@endforeach</select></div>
    <div><label for="c-interest">Interest</label>
        <select id="c-interest" name="interest"><option value="">Any interest</option>@foreach ($interests as $k => $v)<option value="{{ $k }}" @selected(old('interest', $c->interest) === $k)>{{ $v[1] }}</option>@endforeach</select></div>
</div>
<p class="muted small">Level and interest decide who hears about new lessons (learners who chose them when joining).</p>
<div class="a-two">
    <div><label for="c-drip">Days between lessons by SMS</label><input id="c-drip" name="drip_days" type="number" min="1" max="30" value="{{ old('drip_days', $c->drip_days ?? 3) }}"></div>
    <div><label for="c-sort">Order on the list</label><input id="c-sort" name="sort" type="number" min="0" max="999" value="{{ old('sort', $c->sort ?? 0) }}"></div>
</div>
<div class="a-two">
    <div><label for="c-slug">Web address (optional)</label><input id="c-slug" name="slug" maxlength="80" pattern="[a-z0-9-]+" value="{{ old('slug', $c->slug) }}" placeholder="made from the title"></div>
    <div><label for="c-status">Status</label>
        <select id="c-status" name="status"><option value="draft" @selected(old('status', $c->status ?? 'draft') === 'draft')>Draft (only staff see it)</option><option value="published" @selected(old('status', $c->status) === 'published')>Published</option></select></div>
</div>
