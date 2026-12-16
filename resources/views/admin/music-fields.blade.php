@php $k = $t->id ?? 'new'; @endphp
<label for="mt-{{ $k }}">Title</label>
<input id="mt-{{ $k }}" name="title" maxlength="150" value="{{ $t ? $t->title : old('title') }}" required>
<label for="ma-{{ $k }}">Artist</label>
<input id="ma-{{ $k }}" name="artist" maxlength="150" value="{{ $t ? $t->artist : old('artist') }}">
<label for="ml-{{ $k }}">Where our licence comes from</label>
<input id="ml-{{ $k }}" name="licence" maxlength="500" value="{{ $t ? $t->licence : old('licence') }}" placeholder="Example: bought from the artist, receipt 123" required>
<label for="ms-{{ $k }}">Start at second (where the best part begins)</label>
<input id="ms-{{ $k }}" name="start_at" type="number" min="0" max="600" value="{{ $t ? $t->start_at : old('start_at', 0) }}">
<label><input type="checkbox" name="meta_only" value="1" @checked($t?->meta_only)> Licence covers Facebook and Instagram only (for example Meta Sound Collection)</label>
