@php $i = 'k'.($k->id ?? 'new'); @endphp
<label for="{{ $i }}-sw">Name (Swahili)</label><input id="{{ $i }}-sw" name="title_sw" maxlength="160" value="{{ $k->title_sw }}" required>
<label for="{{ $i }}-en">Name (English)</label><input id="{{ $i }}-en" name="title_en" maxlength="160" value="{{ $k->title_en }}" required>
<label for="{{ $i }}-bsw">What is inside, one per line (Swahili)</label><textarea id="{{ $i }}-bsw" name="body_sw" rows="4" maxlength="3000">{{ $k->body_sw }}</textarea>
<label for="{{ $i }}-ben">What is inside, one per line (English)</label><textarea id="{{ $i }}-ben" name="body_en" rows="4" maxlength="3000">{{ $k->body_en }}</textarea>
<div class="a-inline">
    <label>Price, TZS (staff only) <input name="price_tzs" type="number" min="0" value="{{ $k->price_tzs }}" required></label>
    <label>In stock (empty: not counted) <input name="stock" type="number" min="0" value="{{ $k->stock }}"></label>
    <label>Order on the page <input name="sort" type="number" min="0" max="999" value="{{ $k->sort }}"></label>
</div>
<label class="a-check"><input type="checkbox" name="active" value="1" @checked($k->active)> Show it on the website</label>
