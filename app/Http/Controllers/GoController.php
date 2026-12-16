<?php

namespace App\Http\Controllers;

use App\Models\Click;
use App\Models\Post;
use App\Models\Setting;
use App\Support\Cta;
use Illuminate\Http\Request;

/** /go/{code}: count the click, then send the visitor to the post's call to action. */
class GoController extends Controller
{
    /** The post that brought this visitor; a request or download in the next 7 days is credited to it. */
    public const COOKIE = 'reho_post';

    public function __invoke(Request $request, string $code)
    {
        $post = Post::where('code', strtoupper($code))->first();
        if (! $post) {
            return redirect('/', 302);
        }

        $platform = substr(preg_replace('/[^a-z]/', '', strtolower((string) $request->query('p'))), 0, 16) ?: null;

        if (Setting::enabled('tracking') && ! $this->isBot($request)) {
            Click::create([
                'code' => $post->code,
                'platform' => $platform,
                'target' => $post->cta,
                'ip_hash' => hash('sha256', $request->ip().config('app.key')),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        }

        return redirect()->away(Cta::destination($post, $platform), 302)
            ->cookie(self::COOKIE, $post->code, 60 * 24 * 7)
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }

    private function isBot(Request $request): bool
    {
        return (bool) preg_match('/bot|crawl|spider|facebookexternalhit|preview|slurp|whatsapp|telegram/i', (string) $request->userAgent());
    }
}
