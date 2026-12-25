<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OfferContact;
use App\Models\OfferHide;
use App\Models\Setting;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** What a signed-in customer does with suggestions: open (one tap), hide, ask for a bundle. And the SMS stop link. */
class OffersController extends Controller
{
    public function go(Request $request, string $lang, int $offer)
    {
        $customer = $this->customer();
        $o = Offer::where('active', true)->find($offer);
        if (! $customer || ! $o || ! Setting::enabled('offers')) {
            return redirect($this->base($lang).'/account');
        }
        OfferContact::create(['offer_id' => $o->id, 'customer_id' => $customer->id, 'channel' => 'tap']);

        return redirect()->away($o->goUrl());
    }

    public function hide(Request $request, string $lang, int $offer)
    {
        if (($customer = $this->customer()) && Offer::whereKey($offer)->exists()) {
            OfferHide::firstOrCreate(['customer_id' => $customer->id, 'offer_id' => $offer]);
        }

        return redirect($this->base($lang).'/account');
    }

    /** "I want this bundle": staff call them back (a lead on the call list). */
    public function bundle(Request $request, string $lang, int $bundle)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        $b = Bundle::where('active', true)->find($bundle);
        if (! $customer || ! $b || ! Setting::enabled('bundles')) {
            return redirect($this->base($lang).'/account');
        }
        if (! OfferContact::where('bundle_id', $b->id)->where('customer_id', $customer->id)->where('created_at', '>', now()->subDay())->exists()) {
            OfferContact::create(['bundle_id' => $b->id, 'customer_id' => $customer->id, 'channel' => 'bundle']);
            Lead::create(['source' => 'contact', 'name' => $customer->name, 'business' => $customer->business_name, 'phone' => $customer->phone,
                'message' => 'Wants the bundle "'.$b->name_sw.'" ('.$b->productNames().', '.rtrim(rtrim(number_format($b->discount_percent, 2), '0'), '.').'% off)']);
            AuditLog::record('bundle.asked', 'customer '.$customer->id, ['bundle' => $b->id]);
        }

        return redirect($this->base($lang).'/account')->with('status', $sw ? 'Asante! Tutakupigia simu hivi punde kukuwekea kifurushi hiki.' : 'Thank you! We will call you soon to set up this bundle.');
    }

    /** The link at the end of every offer SMS. */
    public function stop(string $token)
    {
        $c = strlen($token) === 10 ? Customer::where('stop_token', $token)->first() : null;
        $c?->update(['offers_sms_off' => true]);
        if ($c) {
            AuditLog::record('offer.sms_stop', 'customer '.$c->id);
        }
        $body = '<div class="container py-5" style="max-width:560px"><div class="alert alert-'.($c ? 'success' : 'warning').'">'
            .($c ? 'Sawa. Hutapokea tena ofa kwa SMS kutoka RehoSpace. Ujumbe muhimu wa akaunti yako (kama kifurushi kuisha) utaendelea kufika.'
                : 'Kiungo hiki si sahihi au kimeshatumika.').'</div></div>';

        return SitePage::response('sw', 'account', 'Ofa kwa SMS', 'Zima ofa kwa SMS', $body)->header('X-Robots-Tag', 'noindex');
    }

    private function customer(): ?Customer
    {
        $c = Auth::guard('customer')->user();

        return $c instanceof Customer && ! $c->blocked ? $c : null;
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }
}
