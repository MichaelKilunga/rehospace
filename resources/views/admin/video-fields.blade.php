@php $k = $v?->id ?? 'new'; @endphp
<label for="vt-{{ $k }}">Title (as people will see it)</label>
<input id="vt-{{ $k }}" name="title" maxlength="200" value="{{ $v?->title }}" required>
<label for="vm-{{ $k }}">One line about it</label>
<input id="vm-{{ $k }}" name="summary" maxlength="300" value="{{ $v?->summary }}">
<label for="vp-{{ $k }}">Product</label>
<select id="vp-{{ $k }}" name="product">@foreach ($products as $key => $name)<option value="{{ $key }}" @selected(($v?->product ?? 'rehospace') === $key)>{{ $name }}</option>@endforeach</select>
<label for="vy-{{ $k }}">YouTube link</label>
<input id="vy-{{ $k }}" name="youtube_url" inputmode="url" value="{{ $v?->youtube_url }}" placeholder="https://youtu.be/...">
<label for="vc-{{ $k }}">Script</label>
<textarea id="vc-{{ $k }}" name="script" rows="6" maxlength="8000">{{ $v?->script }}</textarea>
