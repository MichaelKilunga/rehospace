<form method="post" action="/admin/offers{{ $o ? '/'.$o->id : '' }}" class="mt">@csrf
    <label>Name (admin only) <input name="name" maxlength="120" required value="{{ $o?->name }}"></label>
    <label>Suggest <select name="product_key">@foreach ($products as $k => $l)<option value="{{ $k }}" @selected($o?->product_key === $k)>{{ $l }}</option>@endforeach</select></label>
    <div class="a-inline">Uses (any of):
        @foreach ($products as $k => $l)<label class="a-check"><input type="checkbox" name="has[]" value="{{ $k }}" @checked(in_array($k, $o?->has ?? [], true))> {{ $l }}</label>@endforeach
    </div>
    <div class="a-inline">
        <label>Number reported by the app <input name="meta_key" maxlength="40" placeholder="receipts_month" value="{{ $o?->meta_key }}"></label>
        <label>Minimum <input name="meta_min" type="number" min="0" value="{{ $o?->meta_min }}"></label>
    </div>
    <label>Headline (Swahili) <input name="headline_sw" maxlength="120" required value="{{ $o?->headline_sw }}"></label>
    <label>Text (Swahili) <input name="body_sw" maxlength="300" value="{{ $o?->body_sw }}"></label>
    <label>Headline (English) <input name="headline_en" maxlength="120" value="{{ $o?->headline_en }}"></label>
    <label>Text (English) <input name="body_en" maxlength="300" value="{{ $o?->body_en }}"></label>
    <label>Link (empty = the product's trial or sign-up page) <input name="url" type="url" maxlength="255" value="{{ $o?->url }}"></label>
    <label>Offer SMS (Swahili; the link and STOP link are added) <input name="sms_sw" maxlength="300" value="{{ $o?->sms_sw }}"></label>
    <div class="a-inline">
        <label class="a-check"><input type="checkbox" name="trial" value="1" @checked($o ? $o->trial : true)> Button says "Try free for 7 days"</label>
        <label class="a-check"><input type="checkbox" name="active" value="1" @checked($o?->active)> Live</label>
        <label>Order <input name="sort" type="number" value="{{ $o?->sort ?? 0 }}"></label>
    </div>
    <button class="a-btn sm">Save offer</button>
</form>
