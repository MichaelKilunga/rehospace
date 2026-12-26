<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreDownload;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use App\Services\PrivateFiles;
use App\Services\Snippe;
use App\Services\Store;
use App\Support\Member;
use App\Support\PdfStamp;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * The learning store (switch "store"): e-books and guides, Familia Pro, mentorship sessions.
 * Buying needs a member sign-in (phone + SMS code); paying is a mobile money prompt on the phone.
 */
class StoreController extends Controller
{
    private const DOWNLOADS_PER_DAY = 10;

    private const READS_PER_DAY = 40;

    public function index(string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $member = Member::current();
        $body = view('hub.store', ['sw' => $sw, 'products' => StoreProduct::onSale()->get(), 'member' => $member])->render();

        return $this->page($lang, 'store', $sw ? 'Duka la Mafunzo | Vitabu na Miongozo ya Programming | RehoSpace' : 'Learning Store | Programming E-books and Guides | RehoSpace',
            $sw ? 'Vitabu, miongozo na mentorship ya programming kwa Kiswahili na Kiingereza kutoka RehoSpace. Lipa kwa simu.'
                : 'Programming e-books, guides and mentorship in Swahili and English from RehoSpace. Pay by mobile money.', $body);
    }

    public function show(Request $request, string $lang, string $slug)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $product = StoreProduct::where('slug', $slug)->where('active', true)->firstOrFail();
        $member = Member::current($request);
        $body = view('hub.store-product', [
            'sw' => $sw, 'p' => $product, 'member' => $member, 'level' => $member ? Store::level($member, $product) : null,
            'prices' => collect($product->offers())->map(fn ($v, $a) => Store::basePrice($product, $a, $member))->all(),
            'byOwner' => Member::viewedByOwner($request), 'ref' => $this->ref($request->query('ref')), 'payReady' => app(Snippe::class)->configured(),
        ])->render();

        return $this->page($lang, 'store/'.$product->slug, $product->title($sw).' | RehoSpace', (string) $product->summary($sw), $body,
            $product->cover ? ['image' => rtrim(config('site.url'), '/').$product->coverUrl(), 'type' => 'product'] : []);
    }

    public function buy(Request $request, string $lang, string $slug, Store $store)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $product = StoreProduct::where('slug', $slug)->where('active', true)->firstOrFail();
        $member = Member::current($request);
        if (! $member) {
            $request->session()->put('member_intended', $product->url($sw));

            return redirect(($sw ? '/sw' : '').'/familia')->with('status', $sw ? 'Ingia kwanza kwa namba yako ya simu, kisha ununue.' : 'Sign in with your phone number first, then buy.');
        }
        if (Member::viewedByOwner($request)) {
            return back()->with('error', 'You are viewing as this member: paying is turned off.');
        }
        $access = $product->isEbook() ? (string) $request->input('access', 'download') : 'buy';
        $base = Store::basePrice($product, $access, $member);
        if ($base === null) {
            return back()->with('error', $sw ? 'Chaguo hilo halipo.' : 'That option is not offered.');
        }
        if (($product->isEbook() && Store::owns($member, $product, $access)) || ($product->type === 'workbook' && Store::owns($member, $product))) {
            return redirect(($sw ? '/sw' : '').'/familia');
        }
        if ($base > 0 && ! app(Snippe::class)->configured()) {
            return back()->with('error', $sw ? 'Malipo hayajawa tayari. Tuandikie WhatsApp.' : 'Payments are not ready yet. Message us on WhatsApp.');
        }
        $data = $request->validate([
            'phone' => [$base > 0 ? 'required' : 'nullable', 'string', 'max:20'], 'coupon' => 'nullable|string|max:30', 'ref' => 'nullable|string|max:16',
        ], $sw ? ['phone.required' => 'Andika namba itakayolipa.'] : []);
        $phone = $base > 0 ? Phone::normalise((string) $data['phone']) : $member->phone;
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if (filled($data['coupon'] ?? null) && ! \App\Models\StoreCoupon::findUsable($data['coupon'], $product)) {
            return back()->withInput()->withErrors(['coupon' => $sw ? 'Kuponi hii haitumiki.' : 'This coupon cannot be used.']);
        }
        if (RateLimiter::tooManyAttempts('store-pay:'.$member->id, 6)) {
            return back()->with('error', $sw ? 'Umejaribu kulipa mara nyingi. Subiri dakika chache.' : 'Too many payment tries. Wait a few minutes.');
        }
        RateLimiter::hit('store-pay:'.$member->id, 900);

        try {
            $order = $store->checkout($member, $product, $phone, $data['coupon'] ?? null, $this->ref($data['ref'] ?? null), $access);
        } catch (RuntimeException) {
            return back()->withInput()->with('error', $sw ? 'Malipo hayakuanza. Hakikisha namba ni sahihi na ujaribu tena.' : 'The payment did not start. Check the number and try again.');
        }

        if ($order->status === 'completed' && $order->amount_tzs === 0) {
            return redirect(($sw ? '/sw' : '').'/familia')->with('status', $sw ? 'Kimeongezwa kwenye maktaba yako.' : 'Added to your library.');
        }

        return redirect(($sw ? '/sw' : '').'/store/order/'.$order->reference);
    }

    public function order(Request $request, string $lang, string $reference)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $order = $this->myOrder($request, $reference);
        $body = view('hub.store-order', ['sw' => $sw, 'o' => $order->load('product')])->render();

        return $this->page($lang, 'store/order', $sw ? 'Malipo | RehoSpace' : 'Payment | RehoSpace', '', $body);
    }

    /** Polled by the waiting page: asks Snippe, never trusts the browser. */
    public function status(Request $request, string $reference, Store $store)
    {
        $order = $this->myOrder($request, $reference);

        return response()->json(['status' => $store->sync($order)]);
    }

    public function download(Request $request, string $lang, string $slug, PrivateFiles $files)
    {
        $sw = $lang === 'sw';
        $member = Member::current($request);
        $product = StoreProduct::where('slug', $slug)->whereIn('type', ['ebook', 'workbook'])->firstOrFail();
        abort_unless($member && Store::owns($member, $product, 'download') && $product->file_key, 403);
        $today = StoreDownload::where('subscriber_id', $member->id)->where('store_product_id', $product->id)->where('kind', 'download')->where('created_at', '>=', now()->subDay())->count();
        if ($today >= self::DOWNLOADS_PER_DAY) {
            return redirect(($sw ? '/sw' : '').'/familia')->with('error', $sw ? 'Umepakua mara nyingi leo. Jaribu kesho.' : 'Too many downloads today. Try again tomorrow.');
        }

        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $product->file_name ?: $product->slug.'.pdf');
        $stamped = $product->isEbook() && PdfStamp::available() ? $this->stampedCopy($files, $product->file_key, $member, $sw) : null;
        $this->logOpen($request, $member, $product, 'download', $stamped !== null);

        if ($stamped) {
            return response()->download($stamped, $name, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
        }

        return $files->download($product->file_key, $name);
    }

    /** Reading online: a page with a viewer (no download button); the PDF itself comes from readFile(). */
    public function read(Request $request, string $lang, string $slug)
    {
        $sw = $lang === 'sw';
        $member = Member::current($request);
        $product = StoreProduct::where('slug', $slug)->where('type', 'ebook')->firstOrFail();
        abort_unless($member && Store::owns($member, $product, 'read') && $product->file_key, 403);
        $body = view('hub.store-read', ['sw' => $sw, 'p' => $product, 'canDownload' => Store::owns($member, $product, 'download')])->render();

        return $this->page($lang, 'store/'.$product->slug.'/read', $product->title($sw).' | RehoSpace', '', $body)->header('X-Robots-Tag', 'noindex');
    }

    public function readFile(Request $request, string $slug, PrivateFiles $files)
    {
        $member = Member::current($request);
        $product = StoreProduct::where('slug', $slug)->where('type', 'ebook')->firstOrFail();
        abort_unless($member && Store::owns($member, $product, 'read') && $product->file_key, 403);
        abort_unless($request->header('X-Reader') === '1', 403);
        $today = StoreDownload::where('subscriber_id', $member->id)->where('store_product_id', $product->id)->where('kind', 'read')->where('created_at', '>=', now()->subDay())->count();
        abort_if($today >= self::READS_PER_DAY, 429);

        $sw = $member->lang !== 'en';
        $file = PdfStamp::available() ? $this->stampedCopy($files, $product->file_key, $member, $sw) : null;
        $stamped = $file !== null;
        if (! $file) {
            $file = $files->fetch($product->file_key);
            abort_unless($file !== null, 502);
        }
        $this->logOpen($request, $member, $product, 'read', $stamped);

        return response()->file($file, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline', 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex'])->deleteFileAfterSend();
    }

    public function sample(string $slug, PrivateFiles $files)
    {
        $this->guard();
        $product = StoreProduct::where('slug', $slug)->where('active', true)->whereNotNull('sample_key')->firstOrFail();

        return $files->download($product->sample_key, $product->slug.'-sample.pdf', 30);
    }

    /** Snippe calls this when a payment changes. It only triggers our own status check, so it needs no trust. */
    public function webhook(Request $request, Store $store)
    {
        $data = (array) $request->input('data', []);
        $ref = $data['metadata']['payment_reference'] ?? $request->input('metadata.payment_reference');
        $gateway = $data['reference'] ?? $request->input('reference');
        $order = StoreOrder::where('status', 'pending')
            ->where(fn ($q) => $q->where('reference', (string) $ref)->orWhere('gateway_reference', (string) $gateway))->first();
        if ($order) {
            $store->sync($order);
        }
        // Reho Academy payments use the same webhook.
        $academy = \App\Models\AcademyOrder::where('status', 'pending')
            ->where(fn ($q) => $q->where('reference', (string) $ref)->orWhere('gateway_reference', (string) $gateway))->first();
        if ($academy) {
            app(\App\Services\AcademyBilling::class)->sync($academy);
        }

        $prog = \App\Models\ProgrammePayment::where('status', 'pending')
            ->where(fn ($q) => $q->where('reference', (string) $ref)->orWhere('gateway_reference', (string) $gateway))->first();
        if ($prog) {
            app(\App\Services\Programmes::class)->sync($prog);
        }

        $client = \App\Models\ClientPayment::where('status', 'pending')
            ->where(fn ($q) => $q->where('reference', (string) $ref)->orWhere('gateway_reference', (string) $gateway))->first();
        if ($client) {
            app(\App\Services\ClientOrders::class)->sync($client);
        }

        // Central payments from our apps (RehoPOS, PillPointOne, PushSMS, Daycare).
        $app = \App\Models\HubPayment::where('status', 'pending')
            ->where(fn ($q) => $q->where('reference', (string) $ref)->orWhere('gateway_reference', (string) $gateway))->first();
        if ($app) {
            app(\App\Services\HubPayments::class)->sync($app);
        }

        return response()->json(['ok' => true]);
    }

    /** Products a member can open (bought, free, or given by Familia Pro), each with ->level set to read or download. */
    public static function library(Subscriber $member)
    {
        return StoreProduct::where(function ($q) use ($member) {
            $q->whereIn('id', StoreOrder::where('subscriber_id', $member->id)->where('status', 'completed')->select('store_product_id'));
            if ($member->isPro()) {
                $q->orWhere(fn ($w) => $w->whereIn('pro_access', ['read', 'download'])->where('active', true));
            }
        })->orderBy('sort')->get()->each(fn (StoreProduct $p) => $p->setAttribute('level', Store::level($member, $p)))->filter(fn ($p) => $p->level)->values();
    }

    /** The e-book with the reader's name and part of their number on every page; null if that fails. */
    private function stampedCopy(PrivateFiles $files, string $key, Subscriber $member, bool $sw): ?string
    {
        $tmp = $files->fetch($key);
        $out = null;
        if ($tmp !== null) {
            $masked = substr($member->phone, 0, 6).'***'.substr($member->phone, -3);
            $out = PdfStamp::stamp($tmp, ($sw ? 'Nakala ya ' : 'Copy for ').($member->name ?: 'Mwanafamilia').' · '.$masked.' · '.now()->format('d/m/Y').' · rehospace.com');
        }
        if ($tmp !== null) {
            @unlink($tmp);
        }

        return $out;
    }

    private function logOpen(Request $request, Subscriber $member, StoreProduct $product, string $kind, bool $stamped): void
    {
        $byOwner = Member::viewedByOwner($request);
        StoreDownload::create(['subscriber_id' => $member->id, 'store_product_id' => $product->id, 'kind' => $kind, 'stamped' => $stamped, 'by_admin' => $byOwner,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')), 'created_at' => now()]);
        AuditLog::record('store.'.$kind, $product->slug, ['member' => $member->id, 'stamped' => $stamped, 'by_owner' => $byOwner]);
    }

    private function myOrder(Request $request, string $reference): StoreOrder
    {
        $member = Member::current($request);
        $order = StoreOrder::where('reference', $reference)->first();
        abort_unless($member && $order && $order->subscriber_id === $member->id, 404);

        return $order;
    }

    private function guard(): void
    {
        abort_unless(Setting::enabled('store'), 404);
    }

    private function ref(?string $ref): ?string
    {
        $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $ref));

        return $ref !== '' ? substr($ref, 0, 16) : null;
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body, array $meta = []): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body, $meta))->header('Content-Type', 'text/html; charset=utf-8');
    }
}
