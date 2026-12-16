<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Lead;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Everyone who asked about a product: follow up, mark the result, keep a note, export. */
class LeadsController extends Controller
{
    public const STATUSES = ['new' => 'New', 'contacted' => 'Contacted', 'won' => 'Bought', 'lost' => 'Did not buy'];

    private function query(Request $request)
    {
        $q = Lead::query()->latest();
        if (array_key_exists((string) $request->query('status'), self::STATUSES)) {
            $q->where('status', $request->query('status'));
        }
        if ($request->filled('source')) {
            $q->where('source', (string) $request->query('source'));
        }
        if ($request->filled('product')) {
            $q->where('product', (string) $request->query('product'));
        }
        if ($request->filled('country')) {
            $q->where('country', (string) $request->query('country'));
        }
        if (($s = trim((string) $request->query('q'))) !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('business', 'like', $like)
                ->orWhere('phone', 'like', $like)->orWhere('ref', 'like', $like));
        }

        return $q;
    }

    public function index(Request $request)
    {
        return view('admin.leads', [
            'leads' => $this->query($request)->paginate(40)->withQueryString(),
            'counts' => Lead::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'sources' => Lead::distinct()->orderBy('source')->pluck('source'),
            'products' => Lead::whereNotNull('product')->distinct()->orderBy('product')->pluck('product'),
            'statuses' => self::STATUSES,
            'countries' => Lead::whereNotNull('country')->selectRaw('country, count(*) as n')->groupBy('country')->orderByDesc('n')->pluck('n', 'country'),
        ]);
    }

    public function update(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(self::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $changes = array_filter(['status' => $data['status'] ?? null]);
        if ($request->has('notes')) {
            $changes['notes'] = trim((string) $data['notes']) ?: null;
        }
        $lead->update($changes);
        AuditLog::record('lead.updated', 'lead '.$lead->id, array_keys($changes));

        return back()->with('status', ($lead->business ?: $lead->name ?: 'Lead').': '.(self::STATUSES[$lead->status] ?? $lead->status).'.');
    }

    public function export(Request $request): StreamedResponse
    {
        AuditLog::record('lead.exported');
        $rows = $this->query($request)->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // Excel reads UTF-8
            fputcsv($out, ['Date', 'Name', 'Business', 'Phone', 'Product', 'Source', 'Post', 'Status', 'Message', 'My notes']);
            foreach ($rows as $l) {
                // A leading = + - @ would run as a formula in Excel.
                $cell = fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'".$v : (string) $v;
                fputcsv($out, array_map($cell, [$l->created_at?->timezone('Africa/Dar_es_Salaam')->format('Y-m-d H:i'), $l->name, $l->business,
                    $l->phone, $l->product, $l->source, $l->ref, self::STATUSES[$l->status] ?? $l->status, $l->message, $l->notes]));
            }
            fclose($out);
        }, 'leads-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
