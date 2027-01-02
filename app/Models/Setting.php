<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Owner switches and small settings. Every module starts off. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    public const SWITCHES = [
        'blog' => 'Blog and share pages',
        'downloads' => 'Public downloads',
        'rehopos_app' => 'RehoPOS phone app: show the Android app on the download pages (the file itself is on rehopos.com/app)',
        'tracking' => 'Click tracking (/go)',
        'visitors' => 'Visitors report: count visits to the website with their place, source, pages and time (see Visitors)',
        'poster' => 'Auto-poster',
        'leads_sms' => 'SMS to the owner on each new lead',
        'lead_reply' => 'SMS "we got your request" to each person who leaves a number (one a day per number)',
        'lead_followups' => 'Follow-up SMS on days 1, 3 and 7 to people who asked or downloaded, until you answer, they buy or they stop',
        'admin_signin_sms' => 'SMS to the owner on an admin sign-in from a new network',
        'indexnow' => 'Tell search engines (IndexNow) the moment a post goes live',
        'staff_access' => 'Staff sign-in (people you add under Staff)',
        'subscribers' => 'Familia ya RehoSpace: sign-up pages, menu entry and messages',
        'subscriber_email' => 'Familia by email: members can confirm an email address, and messages can go out by email too',
        'store' => 'Learning store: store pages and paying by mobile money',
        'store_sale_sms' => 'SMS to the owner on each store sale and Reho Academy payment',
        'programmes' => 'Programmes: IPT, internships and short courses, applications from RehoForms, payment links',
        'programme_sms' => 'SMS to the owner on each new programme application',
        'client_orders' => 'Client orders: payment links for kits, setup, support and projects, and support renewals by SMS',
        'kits' => 'Hardware kits: the /kits page (no prices shown)',
        'agents' => 'Agents: the company agent area, agent links and clients they register',
        'referrals' => 'Customers bring customers: any Familia member gets their own link (needs Agents on and a reward set under Agents)',
        'partners' => 'RehoSpace Partners: /partners list, applications, profiles and the agreement signed by SMS code',
        'talent' => 'Talent: /talent list, profiles with consent, requests from employers',
        'learning' => 'Free lessons: /learn and /sw/learn course pages, and lessons by SMS at each learner\'s pace',
        'tools' => 'Free tools: /tools and /sw/zana (profit, receipt, expiry loss, tax, SMS, fee plan)',
        'videos' => 'Videos page: /videos, from YouTube links only',
        'post_music' => 'Music in video posts: our licensed songs are put into videos before they go out (see Music)',
        'tiktok_auto' => 'TikTok posts by itself: scheduled videos go out with your saved TikTok choices (Admin > TikTok settings); TikTok must be connected',
        'post_music_pictures' => 'Picture posts too: Facebook and Instagram get them as a 30-second video with music',
        'payments_campaign' => 'Digital payments page: /digital-payments and the three-tap check (GN 158C)',
        'academy' => 'Reho Academy: academy pages, sign-ups, payments and reminders',
        'accounts' => 'RehoSpace accounts: customers sign in at /account (SMS code or email + password) and see their products; apps report their owners',
        'accounts_apps' => 'Sign in with RehoSpace: our apps sign customers in through their RehoSpace account (needs RehoSpace accounts on)',
        'account_reminders' => 'Account reminders: SMS 7 days and 1 day before a customer\'s product ends, with a link to their account (needs RehoSpace accounts on)',
        'offers' => 'Offers: cross-sell suggestions on customers\' account page (one tap to try, each can be hidden); rules in Admin > Offers (needs RehoSpace accounts on)',
        'bundles' => 'Bundles: products together with a discount, shown on the account page; "I want this" puts the customer on the call list',
        'account_referrals' => 'Account referrals: customers share an invite link; when the business they bring starts paying, they earn SMS credits (amount in Admin > Offers)',
        'offer_sms' => 'Offer SMS: staff can send an offer by SMS to the customers it matches (each SMS has a STOP link)',
        'central_payments' => 'Central payments: subscriptions, SMS top-ups and licences paid in our apps go through RehoSpace\'s Snippe key here, listed under Payments (each app also has its own switch; apps use their own Snippe while this is off)',
        'pango' => 'Pango (rent reminders, pango.rehospace.com): shown on the account page, the workspace and the digital payments check. Turn on when Pango is open to everyone',
        'workspace' => 'RehoSpace Workspace: customers connect their own TikTok and schedule posts from /account/workspace (needs RehoSpace accounts on)',
    ];

    public static function get(string $key, $default = null)
    {
        $all = Cache::rememberForever('settings.all', fn () => static::pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function put(string $key, $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings.all');
    }

    public static function enabled(string $switch): bool
    {
        return (bool) static::get('switch.'.$switch, false);
    }
}
