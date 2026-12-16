<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Video;
use App\Support\YouTube;
use Illuminate\Http\Request;

/** Videos to record: read the script, record, upload to YouTube, paste the link. It then shows on /videos. */
class VideosAdminController extends Controller
{
    public function index()
    {
        $videos = Video::orderBy('sort')->orderBy('id')->get();

        return view('admin.videos', [
            'waiting' => $videos->whereNull('youtube_url')->values(),
            'done' => $videos->whereNotNull('youtube_url')->sortByDesc('published_at')->values(),
            'products' => Post::PRODUCTS,
            'on' => Setting::enabled('videos'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->check($request);
        $next = (int) substr((string) Video::where('code', 'like', 'V%')->orderByDesc('id')->value('code'), 1) + 1;
        while (Video::where('code', 'V'.$next)->exists()) {
            $next++;
        }
        $v = Video::create($data + ['code' => 'V'.$next, 'sort' => (int) Video::max('sort') + 1]);
        AuditLog::record('video.added', $v->code);

        return redirect('/admin/videos')->with('status', $v->title.($v->youtube_url ? ' is on the videos page.' : ' is on the list to record.'));
    }

    public function update(Request $request, Video $video)
    {
        $data = $this->check($request, $video);
        $video->update($data);
        AuditLog::record('video.saved', $video->code, array_keys($video->getChanges()));

        return redirect('/admin/videos')->with('status', $video->title.($video->youtube_url ? ' is on the videos page.' : ' saved.'));
    }

    public function destroy(Video $video)
    {
        $video->delete();
        AuditLog::record('video.deleted', $video->code, ['title' => $video->title]);

        return redirect('/admin/videos')->with('status', $video->title.' removed. It is still on YouTube if you uploaded it.');
    }

    private function check(Request $request, ?Video $video = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:300'],
            'product' => ['required', 'in:'.implode(',', array_keys(Post::PRODUCTS))],
            'script' => ['nullable', 'string', 'max:8000'],
            'youtube_url' => ['nullable', 'string', 'max:255', YouTube::rule()],
        ]);
        $id = YouTube::id($data['youtube_url'] ?? null);
        $data['youtube_url'] = $id ? YouTube::watch($id) : null;
        $data['published_at'] = $id ? ($video?->published_at ?? now()) : null;

        return $data;
    }
}
