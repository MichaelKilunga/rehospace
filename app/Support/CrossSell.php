<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\OfferContact;
use App\Models\Referral;
use App\Models\Setting;
use App\Services\Sms;

/** Phase 4 helpers: referrals and offer SMS. Every part has its own switch, all off until the owner turns them on. */
final class CrossSell
{
    /** A new account opened from someone's invite link. Only brand-new accounts with no products count. */
    public static function noteReferral(Customer $customer, ?string $code): void
    {
        if (! $code || ! Setting::enabled('account_referrals') || $customer->created_at?->lt(now()->subMinutes(30))
            || $customer->products()->exists() || Referral::where('referred_id', $customer->id)->exists()) {
            return;
        }
        $by = Customer::where('ref_code', $code)->where('id', '!=', $customer->id)->where('blocked', false)->first();
        if ($by) {
            Referral::create(['referrer_id' => $by->id, 'referred_id' => $customer->id]);
            AuditLog::record('referral.joined', 'customer '.$customer->id, ['by' => $by->id]);
        }
    }

    /** An app reported that a referred business pays: the one who brought them has earned SMS credits. */
    public static function maybeEarned(Customer $customer, string $productKey, string $status): void
    {
        if ($status !== 'active' || ! Setting::enabled('account_referrals')) {
            return;
        }
        $r = Referral::where('referred_id', $customer->id)->where('status', 'waiting')->first();
        $credits = (int) Setting::get('referrals.credits', 0);
        if (! $r || $credits <= 0) {
            return;
        }
        $r->update(['status' => 'earned', 'credits' => $credits, 'product_key' => $productKey, 'earned_at' => now()]);
        AuditLog::record('referral.earned', 'customer '.$r->referrer_id, ['referral' => $r->id, 'credits' => $credits]);
    }

    /** The offer SMS for one customer, with the stop link at the end. */
    public static function smsText(Offer $offer, Customer $customer): string
    {
        $text = trim((string) ($offer->sms_sw ?: $offer->headline_sw)).' '.$offer->goUrl();

        return $text."\nSTOP: ".rtrim((string) config('app.url'), '/').'/stop/'.$customer->stopToken();
    }

    /**
     * Send the offer SMS to everyone it matches who has not said stop and has not had this offer by SMS.
     *
     * @return array{sent: int, skipped: int}
     */
    public static function sendSms(Offer $offer, Sms $sms, int $max = 200): array
    {
        $done = OfferContact::where('offer_id', $offer->id)->where('channel', 'sms')->pluck('customer_id')->all();
        $sent = $skipped = 0;
        foreach ($offer->audience() as $c) {
            if ($sent >= $max) {
                break;
            }
            if ($c->offers_sms_off || in_array($c->id, $done, true)) {
                $skipped++;

                continue;
            }
            if ($sms->send($c->phone, self::smsText($offer, $c), 'offer-'.$offer->id.'-'.$c->id)) {
                OfferContact::create(['offer_id' => $offer->id, 'customer_id' => $c->id, 'channel' => 'sms']);
                $sent++;
            }
        }
        AuditLog::record('offer.sms', 'offer '.$offer->id, ['sent' => $sent, 'skipped' => $skipped]);

        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
