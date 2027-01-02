<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademyOrder;
use App\Models\AgentSale;
use App\Models\ClientPayment;
use App\Models\Download;
use App\Models\Earning;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\ProgrammePayment;
use App\Models\StoreOrder;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Owner only: from a page visit to a payment, and what came in from each source, week by week. Read from the tables where each sale is kept. */
class MoneyController extends Controller
{
    private const TZ = 'Africa/Dar_es_Salaam';

    public const SOURCES = [
        'licences' => 'Offline licences',
        'orders' => 'Client orders and kits',
        'store' => 'Learning store',
        'academy' => 'Reho Academy',
        'programmes' => 'Programmes',
        'agents' => 'Payments in our systems, brought by agents',
    ];

    public function index(Request $request)
    {
        $weeks = in_array((int) $request->query('weeks'), [4, 8, 13], true) ? (int) $request->query('weeks') : 8;
        $start = now()->timezone(self::TZ)->startOfWeek(Carbon::MONDAY)->subWeeks($weeks - 1);
        $from = $start->copy()->utc();
        $money = self::payments($from);

        $byWeek = collect(range(0, $weeks - 1))->map(function ($i) use ($start, $money) {
            $a = $start->copy()->addWeeks($i);
            $rows = $money->filter(fn ($p) => $p['at']->gte($a) && $p['at']->lt($a->copy()->addWeek()));

            return ['label' => $a->format('d M').' – '.$a->copy()->addDays(6)->format('d M'), 'total' => $rows->sum('amount'),
                'by' => collect(self::SOURCES)->map(fn ($l, $k) => $rows->where('source', $k)->sum('amount'))];
        });

        $visits = DB::table('daily_visits')->where('day', '>=', $start->toDateString());
        $tools = (clone $visits)->where(fn ($q) => $q->where('page', 'like', '/tools/%')->orWhere('page', 'like', '/sw/zana/%'));

        return view('admin.money', [
            'weeks' => $weeks, 'byWeek' => $byWeek, 'total' => $money->sum('amount'), 'sources' => self::SOURCES,
            'bySource' => collect(self::SOURCES)->map(fn ($l, $k) => $money->where('source', $k)->sum('amount')),
            'funnel' => [
                'Page visits' => (int) (clone $visits)->sum('n'),
                'Free tools opened' => (int) $tools->sum('n'),
                'People who left a number' => Lead::whereIn('source', [...Lead::SOURCES, 'download'])->where('created_at', '>=', $from)->distinct()->count('phone'),
                'Downloads' => Download::where('created_at', '>=', $from)->count(),
                'Installed and started' => InstallEvent::where('event', 'install_registered')->where('happened_at', '>=', $from)->count(),
                'Payments' => $money->count(),
            ],
            'pages' => (clone $visits)->selectRaw('page, sum(n) as total')->groupBy('page')->orderByDesc('total')->limit(10)->pluck('total', 'page'),
            'leadSources' => Lead::where('created_at', '>=', $from)->selectRaw('source, count(*) as n')->groupBy('source')->orderByDesc('n')->pluck('n', 'source'),
            'countries' => Lead::where('created_at', '>=', $from)->whereNotNull('country')->selectRaw('country, count(*) as n')->groupBy('country')->orderByDesc('n')->pluck('n', 'country')
                ->mapWithKeys(fn ($n, $c) => [Phone::COUNTRIES[$c][0] ?? $c => $n]),
            'owed' => (int) Earning::where('status', 'owed')->sum('amount_tzs'),
            'waiting' => Lead::toCall()->count(),
        ]);
    }

    /** Every confirmed payment since then: [source, amount, at]. Refunded and undone ones are left out. */
    public static function payments(Carbon $from): Collection
    {
        $row = fn (string $source) => fn ($p) => ['source' => $source, 'amount' => (int) $p->amount, 'at' => Carbon::parse($p->at, 'UTC')];
        $done = fn ($q) => $q->where('status', 'completed')->where('completed_at', '>=', $from)->toBase()->get(['amount_tzs as amount', 'completed_at as at']);

        return collect()
            ->concat(InstallEvent::where('event', 'licence_bought')->where('amount_tzs', '>', 0)->where('happened_at', '>=', $from)->toBase()->get(['amount_tzs as amount', 'happened_at as at'])->map($row('licences')))
            ->concat($done(ClientPayment::whereHas('order', fn ($o) => $o->where('status', '!=', 'refunded')))->map($row('orders')))
            ->concat($done(StoreOrder::query())->map($row('store')))
            ->concat($done(AcademyOrder::query())->map($row('academy')))
            ->concat($done(ProgrammePayment::query())->map($row('programmes')))
            // A licence sold through an agent is already counted under licences.
            ->concat(AgentSale::whereNull('reversed_at')->where('reference', 'not like', 'licence-%')->where('happened_at', '>=', $from)->toBase()->get(['amount_tzs as amount', 'happened_at as at'])->map($row('agents')));
    }
}
