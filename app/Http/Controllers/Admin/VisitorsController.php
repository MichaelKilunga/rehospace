<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Download;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Visit;
use App\Services\Visitors;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Who comes to the website, from where, for how long, and which sources bring people who ask. */
class VisitorsController extends Controller
{
    public const PERIODS = [1 => 'Today', 7 => '7 days', 30 => '30 days', 90 => '90 days'];

    public const WHO = ['people' => 'Real people', 'unsure' => 'Not confirmed', 'all' => 'Both'];

    public function index(Request $request)
    {
        [$days, $from, $filters] = $this->read($request);
        $now = CarbonImmutable::now();
        $base = $this->visits($from, $now, $filters);
        $robots = DB::table('robot_hits')->where('day', '>=', $from->timezone(Visitors::TZ)->toDateString())
            ->selectRaw('name, kind, sum(n) as n')->groupBy('name', 'kind')->orderByDesc('n')->get();

        return view('admin.visitors', [
            'on' => Setting::enabled('visitors'), 'days' => $days, 'periods' => self::PERIODS, 'filters' => $filters, 'who' => self::WHO,
            'split' => collect(self::WHO)->map(fn ($l, $k) => $this->visits($from, $now, ['who' => $k] + $filters)->count()),
            'robots' => $robots, 'robotTotal' => (int) $robots->sum('n'),
            'now' => $this->totals($base),
            // The same length of time just before, up to the same hour, so "today" is compared fairly.
            'before' => $this->totals($this->visits($from->subDays($days), $now->subDays($days), $filters)),
            'online' => Visit::where('human', true)->where('last_at', '>=', $now->subMinutes(2))->count(),
            'chart' => $days === 1 ? $this->byHour($base) : $this->byDay($base, $from, $days),
            'hours' => $this->byHour($base),
            'countries' => $this->group($base, 'country', 12), 'cities' => $this->cities($base),
            'sources' => $this->group($base, 'source', 14), 'devices' => $this->group($base, 'device', 5),
            'posts' => $posts = $this->group((clone $base)->whereNotNull('post_code'), 'post_code', 10),
            'postTitles' => Post::whereIn('code', $posts->pluck('name'))->get(['id', 'code', 'title'])->keyBy('code'),
            'websites' => $this->group((clone $base)->where('source', 'website'), 'source_host', 8),
            'pages' => DB::table('visit_pages')->joinSub((clone $base)->select('id'), 'v', 'v.id', '=', 'visit_pages.visit_id')
                ->selectRaw('page, count(*) as n, count(distinct visit_id) as visits, avg(seconds) as seconds')->groupBy('page')->orderByDesc('n')->limit(15)->get(),
            'exits' => (clone $base)->selectRaw('exit_page, count(*) as n')->groupBy('exit_page')->pluck('n', 'exit_page'),
            'recent' => (clone $base)->with('views')->latest('id')->limit(20)->get(),
            'downloads' => Download::where('created_at', '>=', $from)->count(),
            'options' => [
                'country' => Visit::whereNotNull('country')->distinct()->orderBy('country')->pluck('country')->mapWithKeys(fn ($c) => [$c => Visitors::countryName($c)])->sort(),
                'source' => Visit::distinct()->pluck('source')->mapWithKeys(fn ($s) => [$s => Visitors::SOURCES[$s] ?? $s])->sort(),
                'device' => collect(['Phone' => 'Phone', 'Computer' => 'Computer', 'Tablet' => 'Tablet']),
            ],
        ]);
    }

    public function export(Request $request)
    {
        [, $from, $filters] = $this->read($request);
        $rows = $this->visits($from, CarbonImmutable::now(), $filters);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8
            fputcsv($out, ['Started', 'Country', 'City', 'Source', 'Website', 'Post', 'First page', 'Last page', 'Pages', 'Seconds', 'Device', 'System', 'WhatsApp', 'Call', 'Left a number', 'Real person']);
            // A leading = + - @ would run as a formula in Excel.
            $cell = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;
            foreach ($rows->lazyById(500) as $v) {
                fputcsv($out, array_map($cell, [$v->started_at->timezone(Visitors::TZ)->format('Y-m-d H:i'), Visitors::countryName($v->country), $v->city,
                    Visitors::SOURCES[$v->source] ?? $v->source, $v->source_host, $v->post_code, $v->landing, $v->exit_page, $v->pages, $v->seconds,
                    $v->device, $v->system, $v->whatsapp ? 'yes' : '', $v->called ? 'yes' : '', $v->left_number ? 'yes' : '', $v->human ? 'yes' : 'not confirmed']));
            }
            fclose($out);
        }, 'visitors-'.now()->timezone(Visitors::TZ)->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function read(Request $request): array
    {
        $days = (int) $request->query('days');
        $days = array_key_exists($days, self::PERIODS) ? $days : 7;
        $filters = array_filter(collect(['country', 'source', 'device'])->mapWithKeys(fn ($k) => [$k => is_string($v = $request->query($k)) ? mb_substr($v, 0, 24) : ''])->all());

        $who = $request->query('who');
        $filters['who'] = is_string($who) && isset(self::WHO[$who]) ? $who : 'people';

        return [$days, CarbonImmutable::now(Visitors::TZ)->startOfDay()->subDays($days - 1)->utc(), $filters];
    }

    private function visits($from, $to, array $filters): Builder
    {
        $who = $filters['who'] ?? 'people';
        unset($filters['who']);

        return Visit::where('started_at', '>=', $from)->where('started_at', '<=', $to)
            ->when($who !== 'all', fn ($q) => $q->where('human', $who === 'people'))
            ->when($filters, fn ($q) => $q->where($filters));
    }

    private function totals(Builder $q): object
    {
        $t = (clone $q)->selectRaw('count(*) as visits, count(distinct visitor) as visitors, coalesce(sum(pages), 0) as pages, coalesce(avg(seconds), 0) as seconds,
            sum(case when pages = 1 and seconds < 10 then 1 else 0 end) as quick, sum(whatsapp) as whatsapp, sum(called) as called, sum(left_number) as leads')->toBase()->first();
        $t = self::numbers($t);
        $t->returning = DB::query()->fromSub((clone $q)->select('visitor')->groupBy('visitor')->havingRaw('count(distinct day) > 1'), 'r')->count();

        return $t;
    }

    /** MySQL gives sums and averages as text ("0.0000" is not empty, so it can't be tested for zero): make them numbers. */
    public static function numbers(object $row): object
    {
        return (object) array_map(fn ($v) => (float) $v == (int) $v ? (int) $v : (float) $v, (array) $row);
    }

    /** One row per value: visits, average time, and how many asked something (WhatsApp, call or a number left). */
    private function group(Builder $q, string $column, int $limit)
    {
        return (clone $q)->selectRaw("$column as name, count(*) as n, avg(seconds) as seconds,
            sum(case when whatsapp = 1 or called = 1 or left_number = 1 then 1 else 0 end) as asked")->groupBy($column)->orderByDesc('n')->limit($limit)->toBase()->get();
    }

    private function cities(Builder $q)
    {
        return (clone $q)->whereNotNull('city')->selectRaw('city as name, country, count(*) as n, avg(seconds) as seconds,
            sum(case when whatsapp = 1 or called = 1 or left_number = 1 then 1 else 0 end) as asked')->groupBy('city', 'country')->orderByDesc('n')->limit(15)->toBase()->get();
    }

    private function byDay(Builder $q, CarbonImmutable $from, int $days): array
    {
        $n = (clone $q)->selectRaw('day, count(*) as n')->groupBy('day')->toBase()->get()->mapWithKeys(fn ($r) => [substr($r->day, 0, 10) => (int) $r->n]);
        $start = $from->timezone(Visitors::TZ);

        return collect(range(0, $days - 1))->map(fn ($i) => $start->addDays($i))
            ->map(fn ($d) => ['label' => $d->format($days > 7 ? 'j M' : 'D'), 'full' => $d->format('D j M'), 'n' => $n[$d->toDateString()] ?? 0])->all();
    }

    private function byHour(Builder $q): array
    {
        $n = (clone $q)->selectRaw('hour, count(*) as n')->groupBy('hour')->toBase()->pluck('n', 'hour');

        return collect(range(0, 23))->map(fn ($h) => ['label' => sprintf('%02d', $h), 'full' => sprintf('%02d:00 to %02d:59', $h, $h), 'n' => (int) ($n[$h] ?? 0)])->all();
    }
}
