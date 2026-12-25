<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Who may do what in the admin. The owner may do everything. A staff member gets one level
 * per area from their role: none, view or edit. Some screens are for the owner only
 * (staff and roles, switches, social connections, security, downloads).
 */
class Access
{
    public const LEVELS = ['none', 'view', 'edit'];

    /** area => [label, what view allows, what edit allows] */
    public const AREAS = [
        'today' => ['Today (hand-posting)', 'See the list', 'Mark "I posted it", try again'],
        'posts' => ['Posts', 'Calendar and post details', 'Edit captions and times, pause, skip, publish now'],
        'leads' => ['Leads', 'See the list', 'Status, notes, CSV download'],
        'stats' => ['Stats', 'See the numbers', '—'],
        'visitors' => ['Visitors', 'See the website visitors report, CSV download', '—'],
        'website' => ['Website', 'See pages and history', 'Edit, preview, publish, restore'],
        'audit' => ['Audit log', 'See the log', '—'],
        'server' => ['Server', 'See the server page', '—'],
        'subscribers' => ['Subscribers (Familia)', 'See the list', 'Remove people, CSV download'],
        'messages' => ['Messages to subscribers', 'See messages and results', 'Write and send messages'],
        'store' => ['Learning store', 'Sales and orders, check a payment', 'Products, prices, coupons, refunds'],
        'programmes' => ['Programmes (IPT, internships)', 'Applications and payments', 'Accept, decline, admit; edit intakes'],
        'orders' => ['Client orders and kits', 'Orders, payments, kits and their prices', 'Make orders, send payment links, mark paid or delivered, kits'],
        'agents' => ['Company agents', 'Agents, their clients and earnings', 'Approve or pause agents, record payouts'],
        'partners' => ['Partners and talent', 'Profiles, jobs and earnings', 'Approve talent, decline, pause, record payouts'],
        'learning' => ['Free lessons', 'Courses, lessons and learners', 'Write courses and lessons, publish, tell learners'],
        'academy' => ['Reho Academy', 'Learners, progress, payments', 'Courses and lessons, tracks, prices, terms, give access'],
        'customers' => ['Customers (RehoSpace accounts)', 'Customers and the products each one uses', 'Add customers, change details, link products, put an account on hold'],
        'offers' => ['Offers and cross-selling', 'Offers, bundles, referrals and the call list', 'Make offers and bundles, send offer SMS, record calls, mark referral SMS given'],
        'workspace' => ['RehoSpace Workspace', 'Customers\' connected social accounts and their posts', 'Cancel a customer\'s scheduled post, disconnect an account'],
    ];

    /** Areas that have nothing to change: "edit" means the same as "view". */
    public const VIEW_ONLY = ['stats', 'visitors', 'audit', 'server'];

    public static function isOwner(): bool
    {
        return request()->hasSession() && request()->session()->get('owner') === true;
    }

    public static function staff(): ?User
    {
        if (self::isOwner() || ! request()->hasSession() || ! request()->session()->has('staff_id')) {
            return null;
        }
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public static function can(string $area, string $level = 'view'): bool
    {
        if (self::isOwner()) {
            return true;
        }
        $user = self::staff();
        if (! $user || ! $user->role || $area === 'owner') {
            return false;
        }

        return self::rank($user->role->level($area)) >= self::rank($level);
    }

    /** First page a staff member may open (their home in the admin). */
    public static function home(): string
    {
        foreach (['today' => '/admin/today', 'posts' => '/admin/posts', 'leads' => '/admin/leads', 'subscribers' => '/admin/subscribers', 'messages' => '/admin/messages', 'store' => '/admin/store', 'programmes' => '/admin/programmes', 'orders' => '/admin/orders', 'agents' => '/admin/agents', 'partners' => '/admin/partners', 'learning' => '/admin/learning', 'academy' => '/admin/academy', 'customers' => '/admin/customers', 'offers' => '/admin/offers', 'workspace' => '/admin/workspace', 'stats' => '/admin/stats', 'visitors' => '/admin/visitors', 'audit' => '/admin/audit', 'server' => '/admin/server'] as $area => $url) {
            if (self::can($area)) {
                return $url;
            }
        }

        return '/admin/me';
    }

    /** The owner is seeing the admin as a staff member ("View as"). */
    public static function viewingAs(): bool
    {
        return request()->hasSession() && is_array(request()->session()->get('view_as'));
    }

    public static function rank(string $level): int
    {
        return max(0, (int) array_search($level, self::LEVELS, true));
    }
}
