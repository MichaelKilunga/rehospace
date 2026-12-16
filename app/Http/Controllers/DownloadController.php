<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Download;
use App\Models\Followup;
use App\Models\Lead;
use App\Models\Release;
use App\Models\Setting;
use App\Services\R2;
use App\Services\Sms;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Free downloads of the offline apps. The visitor gives a business name and phone
 * first; they get a download code (on screen and by SMS) that the app asks for on
 * its first run, which links download -> install -> purchase.
 */
class DownloadController extends Controller
{
    public const APPS = [
        'rehopos' => [
            'name' => 'RehoPOS Offline',
            'for' => ['Kwa maduka: mauzo, stoo, madeni na ripoti, bila internet.', 'For shops: sales, stock, debts and reports, with no internet.'],
            'logo' => 'img/products/rehopos-logo.webp',
        ],
        'pillpointone' => [
            'name' => 'PillPointOne Offline',
            'for' => ['Kwa maduka ya dawa: mauzo, batch na tarehe za kuisha, madeni na faida, bila internet.', 'For pharmacies: sales, batches and expiry, debts and profit, with no internet.'],
            'logo' => 'img/products/pillpointone-logo.webp',
        ],
    ];

    public function index(string $lang = 'en'): Response
    {
        $sw = $lang === 'sw';
        $releases = collect(array_keys(self::APPS))->mapWithKeys(fn ($p) => [$p => Release::currentFor($p)]);
        $on = Setting::enabled('downloads');
        $body = view('hub.downloads', ['sw' => $sw, 'apps' => self::APPS, 'releases' => $releases, 'on' => $on])->render();

        return $this->page($lang, 'download',
            $sw ? 'Pakua RehoPOS na PillPointOne Bure | RehoSpace' : 'Download RehoPOS and PillPointOne Free | RehoSpace',
            $sw ? 'Pakua bure mifumo ya offline ya RehoPOS (maduka) na PillPointOne (maduka ya dawa) kwa Windows. Jaribu siku 7 bure, kisha nunua ndani ya app kwa simu.'
                : 'Free download of the offline RehoPOS (shops) and PillPointOne (pharmacies) apps for Windows. Try free for 7 days, then buy inside the app by mobile money.',
            $body);
    }

    public function show(Request $request, string $lang, string $product): Response
    {
        $sw = $lang === 'sw';
        $app = self::APPS[$product];
        $release = Release::currentFor($product);
        $ref = $this->ref($request->query('ref'));
        $platform = $this->platform($request->query('p'));
        $on = Setting::enabled('downloads') && $release !== null;

        $body = view('hub.download', compact('sw', 'app', 'product', 'release', 'ref', 'platform', 'on'))->render();

        return $this->page($lang, "download/$product",
            ($sw ? 'Pakua ' : 'Download ').$app['name'].($sw ? ' Bure | RehoSpace' : ' Free | RehoSpace'),
            $app['for'][$sw ? 0 : 1].($sw ? ' Pakua bure, jaribu siku 7.' : ' Free download, 7 days free.'),
            $body);
    }

    public function store(Request $request, string $lang, string $product, Sms $sms)
    {
        $sw = $lang === 'sw';
        $release = Release::currentFor($product);
        abort_unless(Setting::enabled('downloads') && $release, 404);

        // Bots fill every field; people never see this one.
        if ($request->filled('website')) {
            return redirect()->back();
        }

        $data = $request->validate([
            'business_name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'ref' => ['nullable', 'string', 'max:16'],
            'p' => ['nullable', 'string', 'max:16'],
        ], [
            'business_name.required' => $sw ? 'Andika jina la biashara yako.' : 'Enter your business name.',
            'phone.required' => $sw ? 'Andika namba yako ya simu.' : 'Enter your phone number.',
        ]);

        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }

        // The same phone asking again for the same product within a day gets the same code.
        $download = Download::where('phone', $phone)->where('product', $product)
            ->where('created_at', '>=', now()->subDay())->latest('id')->first();

        if (! $download) {
            $download = Download::create([
                'code' => Download::newCode(),
                'release_id' => $release->id,
                'product' => $product,
                'business_name' => trim($data['business_name']),
                'phone' => $phone,
                'ref' => $this->ref($data['ref'] ?? null),
                'hub_agent_id' => Setting::enabled('agents') ? \App\Models\HubAgent::active($request->cookie(\App\Models\HubAgent::COOKIE))?->id : null,
                'platform' => $this->platform($data['p'] ?? null),
                'ip_hash' => hash('sha256', $request->ip().config('app.key')),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);

            Lead::create([
                'source' => 'download', 'business' => $download->business_name, 'phone' => $phone,
                'product' => $product, 'ref' => $download->ref, 'message' => 'Asked for '.$release->file_name,
            ]);

            if (Setting::enabled('followups')) {
                foreach ([1 => 1, 5 => 5, 8 => 8] as $day => $offset) {
                    Followup::create(['download_id' => $download->id, 'day' => $day, 'due_at' => now()->addDays($offset)->setTime(10, 0)]);
                }
            }

            $this->sendCode($download, $sw, $sms);
        }

        return redirect()->to($this->readyUrl($download, $lang));
    }

    public function ready(string $lang, string $code): Response
    {
        $sw = $lang === 'sw';
        $download = Download::where('code', strtoupper($code))->firstOrFail();
        $app = self::APPS[$download->product];
        $release = Release::currentFor($download->product) ?? $download->release;
        $getUrl = URL::temporarySignedRoute('download.get', now()->addHours(24), ['code' => $download->code]);

        $body = view('hub.download-ready', compact('sw', 'download', 'app', 'release', 'getUrl'))->render();

        return response(SitePage::wrap($lang, 'download/'.$download->product, ($sw ? 'Code yako ya kupakua' : 'Your download code').' | RehoSpace', $app['for'][$sw ? 0 : 1], $body))
            ->header('Content-Type', 'text/html; charset=utf-8')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** Signed link from the ready page: count it and hand over a short-lived R2 link. */
    public function get(string $code, R2 $r2)
    {
        $download = Download::where('code', strtoupper($code))->firstOrFail();
        $release = Release::currentFor($download->product) ?? $download->release;
        abort_unless($release && Setting::enabled('downloads'), 404);

        $download->increment('fetches');
        AuditLog::record('download.fetch', $download->code, ['release' => $release->version]);

        // A release hosted elsewhere (e.g. rehopos.com/downloads) is a full https link.
        if ($release->isExternal()) {
            return redirect()->away($release->file_key)->header('Cache-Control', 'no-store');
        }

        if (! $r2->configured()) {
            abort(503, 'Downloads are being set up.');
        }

        return redirect()->away($r2->presignedGet($release->file_key, config('hub.downloads_link_minutes'), $release->file_name))
            ->header('Cache-Control', 'no-store');
    }

    private function sendCode(Download $d, bool $sw, Sms $sms): void
    {
        $name = self::APPS[$d->product]['name'];
        $link = url(($sw ? '/sw' : '').'/d/'.$d->code);
        $text = $sw
            ? "RehoSpace: Code yako ya $name ni {$d->code}. Iandike ukifungua app mara ya kwanza. Pakua hapa: $link. Msaada: 0745 814 072"
            : "RehoSpace: Your $name code is {$d->code}. Type it when you first open the app. Download: $link. Help: 0745 814 072";

        $owner = Setting::enabled('leads_sms');
        dispatch(function () use ($d, $text, $sms, $owner, $name) {
            if ($sms->send($d->phone, $text, 'download-'.$d->code)) {
                $d->forceFill(['sms_sent_at' => now()])->save();
            }
            if ($owner) {
                $sms->owner("New download: {$d->business_name} ({$d->phone}) $name".($d->ref ? " from {$d->ref}" : ''), 'lead-'.$d->code);
            }
        })->afterResponse();
    }

    private function readyUrl(Download $d, string $lang): string
    {
        return url(($lang === 'sw' ? '/sw' : '').'/d/'.$d->code);
    }

    private function ref(?string $ref): ?string
    {
        $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $ref));

        return $ref !== '' ? substr($ref, 0, 16) : null;
    }

    private function platform(?string $p): ?string
    {
        $p = strtolower(preg_replace('/[^a-z]/i', '', (string) $p));

        return $p !== '' ? substr($p, 0, 16) : null;
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}
