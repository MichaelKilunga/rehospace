@extends('admin.layout')
@section('title', 'TikTok settings')
@section('content')
@php
    $labels = ['PUBLIC_TO_EVERYONE' => 'Everyone', 'MUTUAL_FOLLOW_FRIENDS' => 'Friends', 'FOLLOWER_OF_CREATOR' => 'Followers'];
    if (old('privacy_level')) {
        $c = ['privacy_level' => old('privacy_level')];
        foreach (['allow_comment', 'allow_duet', 'allow_stitch', 'disclose', 'your_brand', 'branded_content'] as $k) $c[$k] = (bool) old($k);
    }
@endphp
<div class="a-card">
    <h1><i class="fab fa-tiktok"></i> TikTok settings</h1>
    <p class="muted">Scheduled posts that have a video go to TikTok by themselves with these choices. Posts with only a picture and no music copy stay on the Today page.</p>

    @if (! $account)
        <div class="a-alert bad">TikTok is not connected. <a href="/admin/connect/tiktok">Connect TikTok</a> first.</div>
    @elseif (($account->extra['mode'] ?? null) !== 'production')
        <div class="a-alert bad">TikTok was connected in test mode. <a href="/admin/connect/tiktok">Connect TikTok again</a> so posts can go out.</div>
    @endif
    @if ($mode !== 'production')<p class="a-note">The server is in TikTok test mode (sandbox): nothing posts by itself.</p>@endif
    @if (! $saved)<p class="a-note">Not saved yet: nothing posts to TikTok by itself until you press Save.</p>@endif

    <form method="post" action="/admin/tiktok/auto">@csrf
        <label for="privacy">Who can view the videos</label>
        <select id="privacy" name="privacy_level" required>
            @foreach ($labels as $k => $v)<option value="{{ $k }}" @selected($c['privacy_level'] === $k)>{{ $v }}</option>@endforeach
        </select>

        <fieldset class="a-checks">
            <legend>Allow users to</legend>
            <label><input type="checkbox" name="allow_comment" value="1" @checked($c['allow_comment'])> Comment</label>
            <label><input type="checkbox" name="allow_duet" value="1" @checked($c['allow_duet'])> Duet</label>
            <label><input type="checkbox" name="allow_stitch" value="1" @checked($c['allow_stitch'])> Stitch</label>
        </fieldset>

        <fieldset class="a-checks">
            <legend>Disclose video content</legend>
            <label><input type="checkbox" name="disclose" value="1" @checked($c['disclose'])> The videos promote goods or services</label>
            <label><input type="checkbox" name="your_brand" value="1" @checked($c['your_brand'])> Your brand <small class="muted">RehoSpace's own products: labelled "Promotional content"</small></label>
            <label><input type="checkbox" name="branded_content" value="1" @checked($c['branded_content'])> Branded content <small class="muted">another brand paid for it: labelled "Paid partnership"</small></label>
        </fieldset>

        <label class="a-toggle"><input type="checkbox" name="on" value="1" @checked($on || ! $saved)> Post to TikTok by itself</label>
        <p class="a-declare">By saving, you agree to TikTok's <a href="https://www.tiktok.com/legal/page/global/music-usage-confirmation/en" target="_blank" rel="noopener">Music Usage Confirmation</a> for every video posted this way.</p>
        <button class="a-btn wide">Save</button>
    </form>
</div>
@endsection
