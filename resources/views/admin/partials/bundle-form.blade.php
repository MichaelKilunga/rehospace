<form method="post" action="/admin/bundles{{ $x ? '/'.$x->id : '' }}" class="mt">@csrf
    <label>Name (Swahili) <input name="name_sw" maxlength="120" required value="{{ $x?->name_sw }}"></label>
    <label>Name (English) <input name="name_en" maxlength="120" value="{{ $x?->name_en }}"></label>
    <div class="a-inline">Products:
        @foreach (\App\Models\CustomerProduct::PRODUCTS as $k => $l)<label class="a-check"><input type="checkbox" name="products[]" value="{{ $k }}" @checked(in_array($k, $x?->products ?? [], true))> {{ $l }}</label>@endforeach
    </div>
    <label>Discount % <input name="discount_percent" type="number" step="0.5" min="0" max="90" required value="{{ $x?->discount_percent ?? 10 }}"></label>
    <label>Note (Swahili) <input name="note_sw" maxlength="300" value="{{ $x?->note_sw }}"></label>
    <label>Note (English) <input name="note_en" maxlength="300" value="{{ $x?->note_en }}"></label>
    <label class="a-check"><input type="checkbox" name="active" value="1" @checked($x?->active)> Live</label>
    <button class="a-btn sm">Save bundle</button>
</form>
