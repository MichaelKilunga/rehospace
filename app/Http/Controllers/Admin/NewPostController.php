<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Support\Cta;
use App\Support\YouTube;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\Process\Process;

/** A social post made by hand in the admin: picture or video, caption, platforms, now or later. The auto-poster does the rest. */
class NewPostController extends Controller
{
    public const TZ = 'Africa/Dar_es_Salaam';

    public function create()
    {
        return view('admin.post-new', [
            'ctas' => collect(Cta::LABELS)->map(fn ($l) => $l[1]),
            'platforms' => PostTarget::PLATFORMS,
            'hand' => config('hub.poster.manual'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'caption' => ['required', 'string', 'max:2200'],
            'title' => ['nullable', 'string', 'max:160'],
            'picture' => ['nullable', 'required_without_all:video,youtube_url', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'video' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime', 'max:61440'],
            'youtube_url' => ['nullable', 'string', 'max:255', YouTube::rule()],
            'product' => ['required', Rule::in(array_keys(Post::PRODUCTS))],
            'lang' => ['required', 'in:sw,en'],
            'cta' => ['required', Rule::in(array_keys(Cta::LABELS))],
            'cta_url' => ['nullable', 'required_if:cta,url', 'url:https', 'max:255'],
            'platforms' => ['required', 'array', 'min:1'],
            'platforms.*' => [Rule::in(PostTarget::PLATFORMS)],
            'when' => ['required', 'in:now,later,draft'],
            'publish_at' => ['nullable', 'required_if:when,later', 'date', 'after:now'],
        ], [
            'picture.required_without_all' => 'Add a picture, a video or a YouTube link.',
            'platforms.required' => 'Tick at least one platform.',
        ]);

        $code = self::nextCode();
        $folder = 'posts/'.now()->format('Y-m');
        $base = $folder.'/'.strtolower($code).'-'.Str::lower(Str::random(5));
        is_dir(public_path('media/'.$folder)) || mkdir(public_path('media/'.$folder), 0750, true);
        $media = [];

        if ($request->hasFile('video')) {
            $request->file('video')->move(public_path('media/'.$folder), basename($base).'.mp4');
            $media[] = ['path' => $base.'.mp4', 'kind' => 'video', 'size' => 'story'];
        }
        if ($request->hasFile('picture')) {
            self::saveJpeg($request->file('picture')->getRealPath(), public_path('media/'.$base.'.jpg'));
            $media[] = ['path' => $base.'.jpg', 'kind' => 'image', 'size' => 'feed'];
        } elseif ($request->hasFile('video') && self::frame(public_path('media/'.$base.'.mp4'), public_path('media/'.$base.'.jpg'))) {
            $media[] = ['path' => $base.'.jpg', 'kind' => 'image', 'size' => 'feed'];   // a picture for link previews and Pinterest
        }

        $title = trim((string) ($data['title'] ?? '')) ?: Str::limit(trim(strtok($data['caption'], "\n")), 80, '');
        $at = match ($data['when']) {
            'later' => CarbonImmutable::parse($data['publish_at'], self::TZ)->utc(),
            default => now(),
        };
        $post = Post::create([
            'type' => 'social', 'code' => $code, 'slug' => strtolower($code).'-'.(Str::slug($title) ?: 'post'),
            'product' => $data['product'], 'lang' => $data['lang'], 'title' => $title, 'caption' => $data['caption'],
            'summary' => Str::limit(strip_tags($data['caption']), 295), 'media' => $media,
            'cover' => collect($media)->firstWhere('kind', 'image')['path'] ?? null,
            'youtube_url' => ($id = YouTube::id($data['youtube_url'] ?? null)) ? YouTube::watch($id) : null,
            'cta' => $data['cta'], 'cta_url' => $data['cta'] === 'url' ? $data['cta_url'] : null,
            'status' => $data['when'] === 'draft' ? 'draft' : 'scheduled', 'publish_at' => $at,
        ]);
        foreach (PostTarget::PLATFORMS as $platform) {
            $post->targets()->create(['platform' => $platform, 'status' => in_array($platform, $data['platforms'], true) ? 'pending' : 'skipped']);
        }
        AuditLog::record('post.created', $code, ['when' => $data['when'], 'platforms' => $data['platforms']]);

        $msg = match ($data['when']) {
            'now' => Setting::enabled('poster') ? ' goes out within a minute.' : ' is ready, but the Auto-poster is off: turn it on at Home.',
            'later' => ' goes out '.$at->setTimezone(self::TZ)->format('D d M, H:i').'.',
            default => ' saved as paused. Press Resume when you want it out.',
        };

        return redirect('/admin/posts/'.$post->id)->with('status', $code.$msg);
    }

    public static function nextCode(): string
    {
        $n = Post::where('code', 'like', 'AD%')->pluck('code')->map(fn ($c) => preg_match('/^AD(\d+)$/', $c, $m) ? (int) $m[1] : 0)->max() ?? 0;
        do {
            $code = sprintf('AD%02d', ++$n);
        } while (Post::where('code', $code)->exists());

        return $code;
    }

    /** JPEG (Instagram takes nothing else), at most 1440 wide, padded with white into the shapes Instagram accepts (4:5 to 1.91:1). */
    public static function saveJpeg(string $from, string $to): void
    {
        $img = @imagecreatefromstring((string) file_get_contents($from));
        if (! $img) {
            throw \Illuminate\Validation\ValidationException::withMessages(['picture' => 'This picture could not be read. Try a JPG or PNG.']);
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, 1440 / $w);
        [$sw, $sh] = [(int) round($w * $scale), (int) round($h * $scale)];
        $ratio = $sw / $sh;
        [$cw, $ch] = $ratio < 0.8 ? [(int) ceil($sh * 0.8), $sh] : ($ratio > 1.91 ? [$sw, (int) ceil($sw / 1.91)] : [$sw, $sh]);
        $out = imagecreatetruecolor($cw, $ch);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, intdiv($cw - $sw, 2), intdiv($ch - $sh, 2), 0, 0, $sw, $sh, $w, $h);
        imageinterlace($out, true);
        imagejpeg($out, $to, 88);
        imagedestroy($img);
        imagedestroy($out);
    }

    /** A still from the first second of the video. */
    private static function frame(string $video, string $to): bool
    {
        $tmp = $to.'.png';
        $p = new Process([config('hub.ffmpeg'), '-y', '-loglevel', 'error', '-ss', '1', '-i', $video, '-frames:v', '1', $tmp]);
        $p->setTimeout(60);
        rescue(fn () => $p->run(), null, false);
        if (! is_file($tmp)) {
            return false;
        }
        rescue(fn () => self::saveJpeg($tmp, $to), null, false);
        @unlink($tmp);

        return is_file($to);
    }
}
