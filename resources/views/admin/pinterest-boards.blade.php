@extends('admin.layout')
@section('title', 'Pinterest board')
@section('content')
<div class="a-card a-narrow">
    <h1>Which board?</h1>
    @if ($sandbox)
        <p class="a-note">The app has only <strong>Trial access</strong>: Pinterest posts stay on the hand-posting list until Pinterest gives it Standard access. Pick the board now so pins start by themselves then.</p>
    @endif
    <form method="post" action="/admin/connect/pinterest/boards">@csrf
        @forelse ($boards as $b)
            <label class="a-radio"><input type="radio" name="board" value="{{ $b['id'] }}" @checked($current === $b['id'] || (! $current && $loop->first))> {{ $b['name'] }}</label>
        @empty
            <p class="muted">No boards yet. Type a name to make one.</p>
        @endforelse
        <label for="new_board" class="mt">Or make a new board</label>
        <input id="new_board" name="new_board" maxlength="50" placeholder="RehoSpace" @if (! $boards) value="RehoSpace" @endif>
        <button class="a-btn wide mt">Save</button>
    </form>
</div>
@endsection
