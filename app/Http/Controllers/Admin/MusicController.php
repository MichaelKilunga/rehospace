<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\MusicTrack;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Music;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Songs we may use in posts. Hearing, adding and switching off; the mixing is in App\Services\Music. */
class MusicController extends Controller
{
    public function index(Music $music)
    {
        return view('admin.music', [
            'tracks' => MusicTrack::orderBy('id')->get(), 'ready' => $music->ready(),
            'on' => Setting::enabled('post_music'), 'pictures' => Setting::enabled('post_music_pictures'),
            'next' => Post::where('status', 'scheduled')->whereNotNull('music_media')->orderBy('publish_at')->limit(6)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->check($request, ['song' => ['required', 'file', 'max:30720', 'mimetypes:audio/mpeg,audio/mp4,audio/x-m4a,audio/wav,audio/x-wav,audio/ogg,audio/aac,audio/x-hx-aac-adts,audio/flac,audio/x-flac,video/mp4'], 'rights' => ['accepted']]);
        $name = Str::lower(Str::random(20)).'.'.($request->file('song')->extension() ?: 'mp3');
        $request->file('song')->move(storage_path('app/private/music'), $name);
        unset($data['song'], $data['rights']);
        $t = MusicTrack::create($data + ['file' => $name]);
        AuditLog::record('music.added', $t->name(), ['licence' => $t->licence]);

        return redirect('/admin/music')->with('status', $t->title.' added.');
    }

    public function update(Request $request, MusicTrack $track, Music $music)
    {
        $track->update($this->check($request) + ['active' => $request->boolean('active')]);
        $music->forget($track);
        AuditLog::record('music.saved', $track->name(), ['active' => $track->active]);

        return redirect('/admin/music')->with('status', $track->title.($track->active ? ' saved.' : ' is off. Waiting posts will not use it.'));
    }

    public function destroy(MusicTrack $track, Music $music)
    {
        $music->forget($track);
        @unlink($track->path());
        $track->delete();
        AuditLog::record('music.deleted', $track->name());

        return redirect('/admin/music')->with('status', $track->title.' deleted. Posts that already went out keep it.');
    }

    public function listen(MusicTrack $track)
    {
        abort_unless(is_file($track->path()), 404);

        return response()->file($track->path(), ['Cache-Control' => 'private, max-age=3600']);
    }

    /** Which song one post uses; the copy with music is made again at once. */
    public function choose(Request $request, Post $post, Music $music)
    {
        abort_if($post->status === 'published', 422);
        $data = $request->validate(['music' => ['nullable', 'string', function ($a, $v, $fail) {
            if ($v !== 'none' && ! (ctype_digit((string) $v) && MusicTrack::whereKey((int) $v)->exists())) {
                $fail('Choose a song from the list.');
            }
        }]]);
        $music->drop($post);
        $post->update(['music' => $data['music'] ?? null]);
        $music->prepare($post);
        AuditLog::record('post.music', $post->code, ['music' => $post->music ?? 'auto']);

        return back()->with('status', $post->code.($post->music === 'none' ? ': no music.' : ($post->music_media ? ': music added, play the video to hear it.' : ': saved.')));
    }

    private function check(Request $request, array $more = []): array
    {
        return array_merge($request->validate($more + [
            'title' => ['required', 'string', 'max:150'],
            'artist' => ['nullable', 'string', 'max:150'],
            'licence' => ['required', 'string', 'min:5', 'max:500'],
            'start_at' => ['nullable', 'integer', 'min:0', 'max:600'],
        ]), ['start_at' => (int) $request->input('start_at'), 'meta_only' => $request->boolean('meta_only')]);
    }
}
