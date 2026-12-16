@extends('admin.layout')
@section('title', $p->exists ? $p->title_en : 'New product')
@section('content')
<p class="small"><a href="/admin/store">&larr; Store</a></p>
<div class="a-head"><h1>{{ $p->exists ? $p->title_en : 'New product' }}</h1>@if ($p->exists && $p->active)<a class="a-link small" href="/store/{{ $p->slug }}" target="_blank" rel="noopener">Open page</a>@endif</div>
<form method="post" action="{{ $p->exists ? '/admin/store/products/'.$p->id : '/admin/store/products' }}" enctype="multipart/form-data">@csrf
<section class="a-card">
    <label for="p-type">Type</label>
    <select id="p-type" name="type">@foreach (\App\Models\StoreProduct::TYPES as $k => $l)<option value="{{ $k }}" @selected(old('type', $p->type) === $k)>{{ $l[1] }}</option>@endforeach</select>
    <label for="p-tsw">Title (Swahili)</label>
    <input id="p-tsw" name="title_sw" value="{{ old('title_sw', $p->title_sw) }}" maxlength="160" required>
    <label for="p-ten">Title (English)</label>
    <input id="p-ten" name="title_en" value="{{ old('title_en', $p->title_en) }}" maxlength="160" required>
    <label for="p-slug">Web address: rehospace.com/store/… (empty: made from the English title)</label>
    <input id="p-slug" name="slug" value="{{ old('slug', $p->slug) }}" maxlength="80" pattern="[a-z0-9-]+">
    <label for="p-price">Price in TZS (e-books: the download price; 0 = free)</label>
    <input id="p-price" name="price_tzs" inputmode="numeric" value="{{ old('price_tzs', $p->price_tzs ?? 0) }}" required>
    <label for="p-days">Days of membership (Familia Pro only)</label>
    <input id="p-days" name="membership_days" inputmode="numeric" value="{{ old('membership_days', $p->membership_days) }}">
    <label for="p-sort">Order in the store (small first)</label>
    <input id="p-sort" name="sort" inputmode="numeric" value="{{ old('sort', $p->sort ?? 0) }}">
    <label for="p-pro">Familia Pro members get</label>
    <select id="p-pro" name="pro_access">@foreach (\App\Models\StoreProduct::PRO_ACCESS as $k => $l)<option value="{{ $k }}" @selected(old('pro_access', $p->pro_access ?? 'none') === $k)>{{ $l }}</option>@endforeach</select>
    <fieldset class="a-checks mt">
        <label><input type="checkbox" name="active" value="1" @checked(old('active', $p->active))> On sale (shows in the store)</label>
    </fieldset>
</section>
<section class="a-card">
    <h2>E-book: how people can get it</h2>
    <p class="small muted">Turn on one or both. A price of 0 makes it free (people still sign in with their phone, which grows the Familia list). Someone who paid to read pays only the difference to download.</p>
    <fieldset class="a-checks">
        <label><input type="checkbox" name="download_on" value="1" @checked(old('download_on', $p->download_on))> Download the PDF, at the price above</label>
        <label><input type="checkbox" name="read_on" value="1" @checked(old('read_on', $p->read_price_tzs !== null))> Read online only (no download button), at this price:</label>
    </fieldset>
    <input name="read_price_tzs" inputmode="numeric" aria-label="Read online price (TZS)" placeholder="TZS, e.g. 2000 (empty or 0 = free)" value="{{ old('read_price_tzs', $p->read_price_tzs) }}">
</section>
<section class="a-card">
    <h2>Words on the page</h2>
    <label for="p-ssw">Short line (Swahili)</label>
    <input id="p-ssw" name="summary_sw" value="{{ old('summary_sw', $p->summary_sw) }}" maxlength="300">
    <label for="p-sen">Short line (English)</label>
    <input id="p-sen" name="summary_en" value="{{ old('summary_en', $p->summary_en) }}" maxlength="300">
    <label for="p-bsw">Description (Swahili, Markdown)</label>
    <textarea id="p-bsw" name="body_sw" rows="8">{{ old('body_sw', $p->body_sw) }}</textarea>
    <label for="p-ben">Description (English, Markdown)</label>
    <textarea id="p-ben" name="body_en" rows="8">{{ old('body_en', $p->body_en) }}</textarea>
</section>
<section class="a-card">
    <h2>Files</h2>
    @if ($p->cover)<p class="small"><img src="{{ $p->coverUrl() }}" alt="" style="max-width:120px;border-radius:8px"></p>@endif
    <label for="p-cover">Cover picture (JPG, PNG, WebP; portrait 4:5 looks best)</label>
    <input id="p-cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp">
    <label for="p-file">The e-book (PDF) or the workbook (Excel .xlsx), up to 60 MB. Kept private: only buyers can open it</label>
    @if ($p->file_key)<p class="small muted">Now: {{ $p->file_name }} ({{ number_format(($p->file_size ?? 0) / 1048576, 1) }} MB). Choose a file only to replace it.</p>@endif
    <input id="p-file" name="file" type="file" accept="application/pdf,.xlsx">
    <label for="p-sample">Free sample (PDF, optional)</label>
    @if ($p->sample_key)<p class="small muted">A sample is uploaded.</p>@endif
    <input id="p-sample" name="sample" type="file" accept="application/pdf">
    <p class="small muted">{{ $stampReady ? 'Each download gets the buyer\'s name and part of their phone number printed at the bottom of every page.' : 'Downloads are not stamped with the buyer\'s name yet (qpdf is not installed on the server).' }}</p>
</section>
<button class="a-btn wide">Save</button>
</form>
@endsection
