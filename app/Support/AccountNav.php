<?php

namespace App\Support;

use App\Models\AcademyLearner;
use App\Models\HubAgent;
use App\Models\Professional;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * One header for every page a signed-in person has: their name, and a tab for each area they really use
 * (their systems, Familia, workspace, academy, agent, partner or work profile, details). Areas the person
 * does not have are not shown, so a shop owner sees two or three tabs, not seven.
 */
class AccountNav
{
    /** @return array{name: string, sub: string, initial: string, tabs: array<int, array{0: string, 1: string, 2: string, 3: bool}>, signout: string} */
    public static function for(Request $request, bool $sw): array
    {
        $b = $sw ? '/sw' : '';
        $here = '/'.trim($request->path(), '/');
        $customer = Setting::enabled('accounts') ? Auth::guard('customer')->user() : null;
        $m = Member::current($request);

        $tabs = [];
        if ($customer) {
            $tabs[] = [$b.'/account', 'fas fa-table-cells-large', $sw ? 'Mifumo yangu' : 'My systems'];
        }
        if (($m || $customer) && SitePage::signinOn()) {
            $tabs[] = [$b.'/familia', 'fas fa-book-open', $sw ? 'Maktaba na malipo' : 'Library and payments'];
        }
        if ($customer && Setting::enabled('workspace')) {
            $tabs[] = [$b.'/account/workspace', 'fab fa-tiktok', 'Workspace'];
        }
        if ($m && Setting::enabled('academy') && AcademyLearner::where('subscriber_id', $m->id)->exists()) {
            $tabs[] = [$b.'/academy/account', 'fas fa-graduation-cap', 'Academy'];
        }
        if ($m && Setting::enabled('agents') && ($agent = HubAgent::where('subscriber_id', $m->id)->first())) {
            $tabs[] = [$b.'/agent', 'fas fa-handshake', $agent->kind === 'customer' ? ($sw ? 'Alika' : 'Invite') : ($sw ? 'Wakala' : 'Agent')];
        }
        if ($m) {
            foreach (Professional::where('subscriber_id', $m->id)->pluck('kind') as $kind) {
                if (Setting::enabled($kind === 'partner' ? 'partners' : 'talent')) {
                    $tabs[] = $kind === 'partner'
                        ? [$b.'/partners/me', 'fas fa-people-carry-box', $sw ? 'Mshirika' : 'Partner']
                        : [$b.'/talent/me', 'fas fa-id-card', $sw ? 'Wasifu wa kazi' : 'Work profile'];
                }
            }
        }
        if ($customer) {
            $tabs[] = [$b.'/account/details', 'fas fa-user-pen', $sw ? 'Taarifa zangu' : 'My details'];
        }
        $tabs = array_map(fn ($t) => [...$t, $here === $t[0] || ($t[0] !== $b.'/account' && str_starts_with($here.'/', $t[0].'/'))], $tabs);

        $name = $customer?->name ?: $m?->name;
        $phone = $customer?->phone ?: $m?->phone;

        return [
            'name' => $name ? ($sw ? 'Habari, ' : 'Hello, ').$name : ($sw ? 'Karibu RehoSpace!' : 'Welcome to RehoSpace!'),
            'sub' => trim(($customer?->business_name ? $customer->business_name.' · ' : '').($phone ? Phone::pretty($phone) : ''), ' ·'),
            'initial' => mb_strtoupper(mb_substr($name ?: 'R', 0, 1)),
            'tabs' => count($tabs) > 1 ? $tabs : [],
            'signout' => $customer ? $b.'/account/signout' : $b.'/familia/signout',
        ];
    }
}
