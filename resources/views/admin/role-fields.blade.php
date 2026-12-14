<label for="{{ $p }}-name">Name</label>
<input id="{{ $p }}-name" name="name" value="{{ $role?->name }}" maxlength="60" required>
<label for="{{ $p }}-desc">What this role is for</label>
<input id="{{ $p }}-desc" name="description" value="{{ $role?->description }}" maxlength="200">
<div class="a-levels mt" role="group" aria-label="Access per area">
    @foreach ($areas as $area => [$label, $view, $edit])
        @php $cur = $role ? $role->level($area) : 'none'; @endphp
        <div class="a-level">
            <span><strong>{{ $label }}</strong><small class="muted">View: {{ $view }}{{ in_array($area, $viewOnly, true) ? '' : ' · Edit: '.$edit }}</small></span>
            <span class="a-seg">
                @foreach (in_array($area, $viewOnly, true) ? ['none', 'view'] : \App\Support\Access::LEVELS as $lvl)
                    <label><input type="radio" name="levels[{{ $area }}]" value="{{ $lvl }}" @checked($cur === $lvl)><span>{{ ucfirst($lvl) }}</span></label>
                @endforeach
            </span>
        </div>
    @endforeach
</div>
<fieldset class="a-checks mt">
    <label><input type="checkbox" name="require_totp" value="1" @checked($role?->require_totp)> Must use the authenticator app to sign in</label>
</fieldset>
