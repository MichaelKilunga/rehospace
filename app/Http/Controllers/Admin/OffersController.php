<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Offer;
use App\Models\OfferContact;
use App\Models\Referral;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\CrossSell;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Phase 4, cross-selling. View: offers, bundles, referrals and each offer's call list.
 * Edit: make and change offers and bundles, send an offer by SMS, record calls, mark referral SMS given.
 */
class OffersController extends Controller
{
    public function index()
    {
        $offers = Offer::orderBy('sort')->orderBy('id')->get();
        $sent = OfferContact::selectRaw('offer_id, channel, count(*) as n')->whereNotNull('offer_id')->groupBy('offer_id', 'channel')->get()
            ->groupBy('offer_id')->map(fn ($rows) => $rows->pluck('n', 'channel'));

        return view('admin.offers', [
            'offers' => $offers,
            'audience' => $offers->mapWithKeys(fn (Offer $o) => [$o->id => $o->audience()->count()]),
            'sent' => $sent,
            'bundles' => Bundle::orderBy('id')->get(),
            'referrals' => Referral::with(['referrer', 'referred'])->latest('id')->limit(100)->get(),
            'credits' => (int) Setting::get('referrals.credits', 0),
            'products' => CustomerProduct::PRODUCTS,
        ]);
    }

    public function saveOffer(Request $request, ?int $offer = null)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'product_key' => ['required', Rule::in(array_keys(CustomerProduct::PRODUCTS))],
            'has' => 'nullable|array', 'has.*' => [Rule::in(array_keys(CustomerProduct::PRODUCTS))],
            'meta_key' => 'nullable|string|max:40|regex:/^[a-z_]+$/',
            'meta_min' => 'nullable|integer|min:0|max:100000000',
            'headline_sw' => 'required|string|max:120', 'body_sw' => 'nullable|string|max:300',
            'headline_en' => 'nullable|string|max:120', 'body_en' => 'nullable|string|max:300',
            'url' => 'nullable|url:https|max:255',
            'sms_sw' => 'nullable|string|max:300',
            'sort' => 'nullable|integer|min:-1000|max:1000',
        ]);
        $data += ['has' => []];
        $data['has'] = array_values($data['has'] ?? []);
        $data['trial'] = $request->boolean('trial');
        $data['active'] = $request->boolean('active');
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $o = $offer ? Offer::findOrFail($offer) : new Offer;
        $o->fill($data)->save();
        AuditLog::record($offer ? 'offer.changed' : 'offer.made', 'offer '.$o->id, ['active' => $o->active]);

        return redirect('/admin/offers')->with('status', 'Offer saved'.($o->active ? ' and live.' : ' (off).'));
    }

    /** The call list: everyone the offer matches now, with what was done. */
    public function show(int $offer)
    {
        $o = Offer::findOrFail($offer);
        $people = $o->audience();
        $contacts = OfferContact::where('offer_id', $o->id)->latest('id')->get()->groupBy('customer_id');

        return view('admin.offer', ['offer' => $o, 'people' => $people, 'contacts' => $contacts,
            'waText' => trim((string) ($o->sms_sw ?: $o->headline_sw)).' '.$o->goUrl()]);
    }

    public function sms(int $offer, Sms $sms)
    {
        abort_unless(Setting::enabled('offer_sms'), 403, 'Turn on the "Offer SMS" switch first.');
        $o = Offer::where('active', true)->findOrFail($offer);
        $r = CrossSell::sendSms($o, $sms);

        return back()->with('status', "Sent {$r['sent']} SMS. Skipped {$r['skipped']} (said stop, or already had it).");
    }

    public function contact(Request $request, int $offer, int $customer)
    {
        $o = Offer::findOrFail($offer);
        $c = Customer::findOrFail($customer);
        $data = $request->validate(['channel' => 'required|in:call,whatsapp', 'result' => 'nullable|string|max:200']);
        if ($data['channel'] === 'whatsapp' && ! $c->whatsapp_ok) {
            return back()->withErrors(['result' => 'This customer has not agreed to WhatsApp offers.']);
        }
        OfferContact::create(['offer_id' => $o->id, 'customer_id' => $c->id, 'channel' => $data['channel'], 'result' => $data['result'] ?? null, 'user_id' => Auth::id()]);

        return back()->with('status', 'Saved.');
    }

    public function saveBundle(Request $request, ?int $bundle = null)
    {
        $data = $request->validate([
            'name_sw' => 'required|string|max:120', 'name_en' => 'nullable|string|max:120',
            'products' => 'required|array|min:2', 'products.*' => [Rule::in(array_keys(CustomerProduct::PRODUCTS))],
            'discount_percent' => 'required|numeric|min:0|max:90',
            'note_sw' => 'nullable|string|max:300', 'note_en' => 'nullable|string|max:300',
        ]);
        $data['products'] = array_values(array_unique($data['products']));
        $data['active'] = $request->boolean('active');
        $b = $bundle ? Bundle::findOrFail($bundle) : new Bundle;
        $b->fill($data)->save();
        AuditLog::record($bundle ? 'bundle.changed' : 'bundle.made', 'bundle '.$b->id, ['discount' => $b->discount_percent, 'active' => $b->active]);

        return redirect('/admin/offers#bundles')->with('status', 'Bundle saved.');
    }

    public function credits(Request $request)
    {
        $data = $request->validate(['credits' => 'required|integer|min:0|max:100000']);
        Setting::put('referrals.credits', (string) $data['credits']);
        AuditLog::record('referral.credits', null, $data);

        return redirect('/admin/offers#referrals')->with('status', 'Saved: new referrals earn '.number_format($data['credits']).' SMS.');
    }

    /** Staff added the SMS to the customer's PushSMS account: mark it given and tell them. */
    public function give(int $referral, Sms $sms)
    {
        $r = Referral::with('referrer', 'referred')->where('status', 'earned')->findOrFail($referral);
        $r->update(['status' => 'given', 'given_at' => now(), 'given_by' => Auth::id()]);
        AuditLog::record('referral.given', 'customer '.$r->referrer_id, ['referral' => $r->id, 'credits' => $r->credits]);
        $who = $r->referred?->business_name ?: $r->referred?->name;
        $sms->send($r->referrer->phone, 'Hongera! '.($who ? $who.' ' : 'Biashara uliyotuletea ').'imeanza kutumia RehoSpace. Tumekuongezea SMS '
            .number_format($r->credits).' bure. Asante kwa kutuletea!', 'referral-'.$r->id);

        return back()->with('status', 'Marked given; the customer was told by SMS.');
    }
}
